#!/usr/bin/env python3
"""
Minería de datos de AutoMarket (CRISP-DM: preparación, modelado, evaluación y despliegue).

Se conecta DIRECTAMENTE a la base MySQL del sistema, entrena tres modelos y escribe sus
resultados en tablas ml_* de la misma base, que consume el tablero public/dashboard.php:

  1. Regresión (Ridge vs Random Forest)  -> valoración del precio de cada vehículo
  2. Agrupamiento K-Means                -> segmentos del inventario
  3. Clasificación (Reg. Logística vs RF) -> probabilidad de que un vehículo se venda

Uso:
    python mineria/entrenar_modelos.py              # entrena, evalúa y publica resultados
    python mineria/entrenar_modelos.py --actualizar # solo puntúa vehículos nuevos (sin reentrenar)

Conexión (por defecto la de WAMP): variable de entorno DB_URL, p. ej.
    mysql+pymysql://root:@127.0.0.1:3306/compraventa_carros
Dependencias: pip install -r mineria/requirements.txt
"""
import argparse, json, os, re, warnings
from pathlib import Path

import joblib
import numpy as np
import pandas as pd
from sqlalchemy import create_engine, text
from sklearn.cluster import KMeans
from sklearn.compose import ColumnTransformer, TransformedTargetRegressor
from sklearn.decomposition import PCA
from sklearn.ensemble import RandomForestClassifier, RandomForestRegressor
from sklearn.inspection import permutation_importance
from sklearn.linear_model import LogisticRegression, Ridge
from sklearn.metrics import (confusion_matrix, f1_score, mean_absolute_error, mean_squared_error, precision_score,
                             r2_score, recall_score, roc_auc_score, silhouette_score)
from sklearn.model_selection import GridSearchCV, StratifiedKFold, cross_val_predict, train_test_split, KFold
from sklearn.pipeline import Pipeline
from sklearn.preprocessing import OneHotEncoder, StandardScaler

warnings.filterwarnings("ignore")
SEED = 42
ANIO_REF = 2026
RAIZ = Path(__file__).resolve().parent
FIG = RAIZ.parent / "docs" / "figuras"
MOD = RAIZ / "modelos"
DB_URL = os.environ.get("DB_URL", "mysql+pymysql://root:@127.0.0.1:3306/compraventa_carros")

FRASES = {  # variables binarias extraídas del texto libre (minería de texto básica)
    "f_unico_dueno": "Único dueño", "f_sin_choques": "Sin choques", "f_llantas_nuevas": "Llantas nuevas",
    "f_mantenimiento": "Mantenimientos al día", "f_camara": "Cámara de reversa", "f_aire": "Aire acondicionado",
    "f_negociable": "Negociable", "f_excelente": "Excelente estado",
}
CAT = ["marca", "tipo", "transmision", "combustible"]
NUM = ["edad", "kilometraje"] + list(FRASES)


# ------------------------------------------------------------------ datos
def cargar(engine):
    q = """SELECT v.id_vehiculo, ma.nombre AS marca, mo.nombre AS modelo, mo.tipo, v.anio, v.precio, v.kilometraje,
                  v.transmision, v.combustible, v.estado, v.ciudad, v.descripcion
           FROM vehiculos v JOIN modelos mo ON mo.id_modelo = v.id_modelo JOIN marcas ma ON ma.id_marca = mo.id_marca"""
    df = pd.read_sql(q, engine)
    df["precio"] = df["precio"].astype(float)
    df["edad"] = ANIO_REF - df["anio"].astype(int)
    for col, frase in FRASES.items():
        df[col] = df["descripcion"].fillna("").str.contains(frase, case=False, regex=False).astype(int)
    return df


def preprocesador(escalar):
    num = StandardScaler() if escalar else "passthrough"
    return ColumnTransformer([("cat", OneHotEncoder(handle_unknown="ignore"), CAT), ("num", num, NUM)])


def rmse(y, p): return float(np.sqrt(mean_squared_error(y, p)))


def nombre_modelo(x):
    return x.replace("_", " ")


# ------------------------------------------------------------------ preparación
def preparacion(df):
    info = {"registros": int(len(df)), "nulos": {c: int(df[c].isna().sum()) for c in ["precio", "anio", "kilometraje"]}}
    atip = {}
    for c in ["precio", "kilometraje"]:
        q1, q3 = df[c].quantile([.25, .75]); iqr = q3 - q1
        lo, hi = q1 - 1.5 * iqr, q3 + 1.5 * iqr
        atip[c] = {"q1": float(q1), "q3": float(q3), "limite_sup": float(hi), "limite_inf": float(lo),
                   "n": int(((df[c] < lo) | (df[c] > hi)).sum())}
    info["atipicos_iqr"] = atip
    info["precio_atipicos_top"] = df.loc[df.precio > atip["precio"]["limite_sup"]].groupby("marca").size().sort_values(ascending=False).head(5).to_dict()
    return info


# ------------------------------------------------------------------ modelo 1: regresión
def regresion(df):
    X, y = df[CAT + NUM], df["precio"]
    Xtr, Xte, ytr, yte = train_test_split(X, y, test_size=.2, random_state=SEED)
    cv = KFold(5, shuffle=True, random_state=SEED)

    def pipe(reg, escalar):  # el objetivo se modela en escala logarítmica (precio sesgado a la derecha)
        return TransformedTargetRegressor(Pipeline([("prep", preprocesador(escalar)), ("m", reg)]),
                                          func=np.log1p, inverse_func=np.expm1)
    cands = {
        "Ridge": (pipe(Ridge(), True), {"regressor__m__alpha": [0.1, 1, 10, 30]}),
        "Random_Forest": (pipe(RandomForestRegressor(random_state=SEED, n_jobs=-1), False),
                          {"regressor__m__n_estimators": [200, 400], "regressor__m__max_depth": [None, 12, 20],
                           "regressor__m__min_samples_leaf": [1, 3]}),
    }
    res, mejores = {}, {}
    for nombre, (p, grid) in cands.items():
        gs = GridSearchCV(p, grid, cv=cv, scoring="neg_root_mean_squared_error", n_jobs=-1).fit(Xtr, ytr)
        pr_te, pr_tr = gs.predict(Xte), gs.predict(Xtr)
        res[nombre] = {"mejores_parametros": {k.split("__")[-1]: v for k, v in gs.best_params_.items()},
                       "cv_rmse": float(-gs.best_score_),
                       "train": {"r2": r2_score(ytr, pr_tr), "rmse": rmse(ytr, pr_tr)},
                       "test": {"r2": r2_score(yte, pr_te), "rmse": rmse(yte, pr_te), "mae": mean_absolute_error(yte, pr_te),
                                "mape": float(np.mean(np.abs(yte - pr_te) / yte) * 100)}}
        mejores[nombre] = gs.best_estimator_
    ganador = min(res, key=lambda k: res[k]["test"]["rmse"])
    # importancia por permutación (sobre el conjunto de prueba) del modelo ganador
    pi = permutation_importance(mejores[ganador], Xte, yte, n_repeats=10, random_state=SEED, scoring="r2", n_jobs=-1)
    imp = pd.DataFrame({"variable": CAT + NUM, "importancia": pi.importances_mean}).sort_values("importancia", ascending=False)
    # predicción fuera de muestra (5 pliegues) para TODOS los vehículos: valoración honesta del precio
    oof = cross_val_predict(mejores[ganador], X, y, cv=cv)
    final = mejores[ganador].fit(X, y)
    joblib.dump(final, MOD / "regresion_precio.joblib")
    return res, ganador, imp, oof, (yte.values, mejores[ganador].predict(Xte))


# ------------------------------------------------------------------ modelo 2: K-Means
def agrupamiento(df):
    Z = df[["precio", "edad", "kilometraje"]].copy()
    sc = StandardScaler().fit(Z)
    Zs = sc.transform(Z)
    sil = {}
    for k in range(2, 9):
        sil[k] = float(silhouette_score(Zs, KMeans(k, n_init=10, random_state=SEED).fit_predict(Zs)))
    # k elegido: mayor silueta entre 3 y 6 (se requieren segmentos interpretables para negocio)
    k = max(range(3, 7), key=lambda i: sil[i])
    km = KMeans(k, n_init=10, random_state=SEED).fit(Zs)
    lab = km.labels_
    perfil = df.assign(cluster=lab).groupby("cluster").agg(
        n=("precio", "size"), precio_medio=("precio", "mean"), edad_media=("edad", "mean"),
        km_medio=("kilometraje", "mean"), vendidos=("estado", lambda s: (s == "vendido").mean() * 100))
    perfil["tipo_frecuente"] = df.assign(cluster=lab).groupby("cluster")["tipo"].agg(lambda s: s.value_counts().index[0])
    # nombre legible según posición de precio
    orden = perfil["precio_medio"].rank(method="first").astype(int)
    etiquetas = {1: "Económicos de alto kilometraje", 2: "Gama media", 3: "Gama media-alta", 4: "Premium recientes",
                 5: "Premium recientes", 6: "Premium recientes"}
    if k == 3: etiquetas = {1: "Económicos de alto kilometraje", 2: "Gama media", 3: "Premium recientes"}
    nombres = {c: etiquetas.get(int(orden[c]), f"Segmento {c}") for c in perfil.index}
    perfil["nombre"] = perfil.index.map(nombres)
    pca = PCA(2, random_state=SEED).fit(Zs)
    coords = pca.transform(Zs)
    joblib.dump({"scaler": sc, "kmeans": km, "nombres": nombres}, MOD / "agrupamiento.joblib")
    return {"k": int(k), "silueta_por_k": sil, "silueta": sil[k], "varianza_pca": float(pca.explained_variance_ratio_.sum())}, perfil, lab, coords


# ------------------------------------------------------------------ modelo 3: clasificación
def clasificacion(df, precio_pred):
    d = df.assign(precio_relativo=df["precio"] / precio_pred)       # precio publicado / precio de mercado estimado
    d = d[d["estado"].isin(["vendido", "disponible"])].copy()      # se excluyen reservados (resultado aún abierto)
    d["y"] = (d["estado"] == "vendido").astype(int)
    feats_num = NUM + ["precio_relativo", "precio"]
    prep = lambda esc: ColumnTransformer([("cat", OneHotEncoder(handle_unknown="ignore"), CAT),
                                          ("num", StandardScaler() if esc else "passthrough", feats_num)])
    X, y = d[CAT + feats_num], d["y"]
    Xtr, Xte, ytr, yte = train_test_split(X, y, test_size=.2, random_state=SEED, stratify=y)
    cv = StratifiedKFold(5, shuffle=True, random_state=SEED)
    cands = {
        "Regresion_Logistica": (Pipeline([("prep", prep(True)), ("m", LogisticRegression(max_iter=2000, class_weight="balanced"))]),
                                {"m__C": [0.01, 0.1, 1, 10]}),
        "Random_Forest": (Pipeline([("prep", prep(False)), ("m", RandomForestClassifier(random_state=SEED, class_weight="balanced", n_jobs=-1))]),
                          {"m__n_estimators": [300], "m__max_depth": [3, 6, None], "m__min_samples_leaf": [5, 15]}),
    }
    res, mejores = {}, {}
    for nombre, (p, grid) in cands.items():
        gs = GridSearchCV(p, grid, cv=cv, scoring="roc_auc", n_jobs=-1).fit(Xtr, ytr)
        pr = gs.predict(Xte); pb = gs.predict_proba(Xte)[:, 1]
        tn, fp, fn, tp = confusion_matrix(yte, pr).ravel()
        res[nombre] = {"mejores_parametros": {k.split("__")[-1]: v for k, v in gs.best_params_.items()},
                       "cv_auc": float(gs.best_score_),
                       "test": {"precision": precision_score(yte, pr), "recall": recall_score(yte, pr), "f1": f1_score(yte, pr),
                                "roc_auc": roc_auc_score(yte, pb), "matriz": {"tn": int(tn), "fp": int(fp), "fn": int(fn), "tp": int(tp)}}}
        mejores[nombre] = gs.best_estimator_
    # línea base: clasificador que siempre predice la clase mayoritaria
    base = float(max(y.mean(), 1 - y.mean()))
    ganador = max(res, key=lambda k: res[k]["test"]["roc_auc"])
    final = mejores[ganador].fit(X, y)
    joblib.dump(final, MOD / "clasificacion_venta.joblib")
    pi = permutation_importance(mejores[ganador], Xte, yte, n_repeats=10, random_state=SEED, scoring="roc_auc", n_jobs=-1)
    imp = pd.DataFrame({"variable": CAT + feats_num, "importancia": pi.importances_mean}).sort_values("importancia", ascending=False)
    return res, ganador, imp, base, {"n": int(len(d)), "vendidos": int(y.sum()), "disponibles": int((1 - y).sum())}


# ------------------------------------------------------------------ publicación en la BD
DDL = [
    "DROP TABLE IF EXISTS ml_predicciones", "DROP TABLE IF EXISTS ml_clusters", "DROP TABLE IF EXISTS ml_metricas",
    "DROP TABLE IF EXISTS ml_importancias",
    """CREATE TABLE ml_metricas (id INT AUTO_INCREMENT PRIMARY KEY, modelo VARCHAR(40) NOT NULL, metrica VARCHAR(40) NOT NULL,
       conjunto VARCHAR(20) NOT NULL, valor DOUBLE NOT NULL, generado DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB""",
    """CREATE TABLE ml_importancias (id INT AUTO_INCREMENT PRIMARY KEY, modelo VARCHAR(40) NOT NULL, variable VARCHAR(40) NOT NULL,
       importancia DOUBLE NOT NULL) ENGINE=InnoDB""",
    """CREATE TABLE ml_clusters (id_cluster TINYINT PRIMARY KEY, nombre VARCHAR(60) NOT NULL, n INT NOT NULL, precio_medio DECIMAL(10,2) NOT NULL,
       edad_media DECIMAL(5,1) NOT NULL, km_medio INT NOT NULL, pct_vendidos DECIMAL(5,1) NOT NULL, tipo_frecuente VARCHAR(20) NOT NULL) ENGINE=InnoDB""",
    """CREATE TABLE ml_predicciones (id_vehiculo INT UNSIGNED PRIMARY KEY, precio_predicho DECIMAL(10,2) NOT NULL, desviacion_pct DECIMAL(7,2) NOT NULL,
       alerta ENUM('sobrevalorado','justo','subvalorado') NOT NULL, id_cluster TINYINT NOT NULL, prob_venta DECIMAL(5,4) NULL, pca_x DOUBLE NULL,
       pca_y DOUBLE NULL, generado DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
       CONSTRAINT fk_mlpred_veh FOREIGN KEY (id_vehiculo) REFERENCES vehiculos (id_vehiculo) ON DELETE CASCADE) ENGINE=InnoDB""",
]
UMBRAL = 15.0  # % de desviación para marcar un precio como sobrevalorado/subvalorado


def alerta(d): return "sobrevalorado" if d > UMBRAL else ("subvalorado" if d < -UMBRAL else "justo")


def publicar(engine, metricas, imp_reg, imp_clf, perfil, pred):
    with engine.begin() as cx:
        for s in DDL: cx.execute(text(s))
        cx.execute(text("INSERT INTO ml_metricas (modelo, metrica, conjunto, valor) VALUES (:m,:k,:c,:v)"), metricas)
        for modelo, imp in [("regresion", imp_reg), ("clasificacion", imp_clf)]:
            cx.execute(text("INSERT INTO ml_importancias (modelo, variable, importancia) VALUES (:m,:v,:i)"),
                       [{"m": modelo, "v": r.variable, "i": float(r.importancia)} for r in imp.itertuples()])
        cx.execute(text("""INSERT INTO ml_clusters VALUES (:id,:n,:c,:p,:e,:k,:v,:t)"""),
                   [{"id": int(i), "n": r.nombre, "c": int(r.n), "p": round(r.precio_medio, 2), "e": round(r.edad_media, 1),
                     "k": int(r.km_medio), "v": round(r.vendidos, 1), "t": r.tipo_frecuente} for i, r in perfil.iterrows()])
        cx.execute(text("""INSERT INTO ml_predicciones (id_vehiculo, precio_predicho, desviacion_pct, alerta, id_cluster, prob_venta, pca_x, pca_y)
                           VALUES (:i,:p,:d,:a,:c,:pv,:x,:y)"""), pred)


def figuras(df, res_reg, ganador, imp_reg, y_te, p_te, perfil, lab, coords, cl_info, imp_clf, clf_res, clf_gan, pred_df):
    import matplotlib; matplotlib.use("Agg")
    import matplotlib.pyplot as plt
    plt.rcParams.update({"font.family": "serif", "font.size": 10, "axes.spines.top": False, "axes.spines.right": False})
    # 1 distribución del precio
    fig, ax = plt.subplots(1, 2, figsize=(8, 3.2))
    ax[0].hist(df["precio"], bins=40, color="#1d4ed8"); ax[0].set_xlabel("Precio (USD)"); ax[0].set_ylabel("Vehículos")
    ax[1].boxplot([df["precio"]], vert=False, widths=.5); ax[1].set_xlabel("Precio (USD)"); ax[1].set_yticks([])
    fig.tight_layout(); fig.savefig(FIG / "fig_distribucion_precio.png", dpi=200); plt.close(fig)
    # 2 real vs predicho
    fig, ax = plt.subplots(figsize=(4.6, 4.2))
    ax.scatter(y_te, p_te, s=14, alpha=.6, color="#1d4ed8"); m = max(y_te.max(), p_te.max())
    ax.plot([0, m], [0, m], "--", color="#dc2626"); ax.set_xlabel("Precio real (USD)"); ax.set_ylabel("Precio predicho (USD)")
    fig.tight_layout(); fig.savefig(FIG / "fig_real_vs_predicho.png", dpi=200); plt.close(fig)
    # 3 importancias regresión
    for nombre, imp, f in [("regresión", imp_reg, "fig_importancia_regresion.png"), ("clasificación", imp_clf, "fig_importancia_clasificacion.png")]:
        t = imp.head(8).iloc[::-1]
        fig, ax = plt.subplots(figsize=(5.4, 3.2)); ax.barh(t["variable"].map(nombre_modelo), t["importancia"], color="#1d4ed8")
        ax.set_xlabel("Importancia por permutación (caída de la métrica)"); fig.tight_layout(); fig.savefig(FIG / f, dpi=200); plt.close(fig)
    # 4 silueta y clústeres
    fig, ax = plt.subplots(1, 2, figsize=(8.4, 3.4))
    ks = list(cl_info["silueta_por_k"]); ax[0].plot(ks, list(cl_info["silueta_por_k"].values()), "o-", color="#1d4ed8")
    ax[0].axvline(cl_info["k"], ls="--", color="#dc2626"); ax[0].set_xlabel("Número de clústeres (k)"); ax[0].set_ylabel("Coeficiente de silueta")
    for c in sorted(set(lab)):
        s = lab == c; ax[1].scatter(coords[s, 0], coords[s, 1], s=9, alpha=.7, label=perfil.loc[c, "nombre"])
    ax[1].set_xlabel("Componente 1"); ax[1].set_ylabel("Componente 2"); ax[1].legend(fontsize=7, frameon=False)
    fig.tight_layout(); fig.savefig(FIG / "fig_clusteres.png", dpi=200); plt.close(fig)


# ------------------------------------------------------------------ flujos
def entrenar(engine):
    MOD.mkdir(exist_ok=True); FIG.mkdir(parents=True, exist_ok=True)
    df = cargar(engine)
    prep = preparacion(df)
    res_reg, gan_reg, imp_reg, oof, (y_te, p_te) = regresion(df)
    cl_info, perfil, lab, coords = agrupamiento(df)
    desv = (df["precio"].values - oof) / oof * 100
    clf_res, gan_clf, imp_clf, base, clf_n = clasificacion(df, oof)
    clf_modelo = joblib.load(MOD / "clasificacion_venta.joblib")
    d_all = df.assign(precio_relativo=df["precio"] / oof)
    prob = clf_modelo.predict_proba(d_all[CAT + NUM + ["precio_relativo", "precio"]])[:, 1]

    metricas = []
    def add(m, k, c, v): metricas.append({"m": m, "k": k, "c": c, "v": float(v)})
    for nombre, r in res_reg.items():
        for c in ("train", "test"):
            for k, v in r[c].items(): add(f"regresion_{nombre}", k, c, v)
        add(f"regresion_{nombre}", "cv_rmse", "cv", r["cv_rmse"])
    add("agrupamiento", "silueta", "todos", cl_info["silueta"]); add("agrupamiento", "k", "todos", cl_info["k"])
    for nombre, r in clf_res.items():
        for k, v in r["test"].items():
            if k != "matriz": add(f"clasificacion_{nombre}", k, "test", v)
        add(f"clasificacion_{nombre}", "cv_auc", "cv", r["cv_auc"])
    add("clasificacion_base", "accuracy_mayoritaria", "test", base)

    pred = [{"i": int(i), "p": round(float(p), 2), "d": round(float(d), 2), "a": alerta(d), "c": int(c), "pv": round(float(pv), 4),
             "x": float(co[0]), "y": float(co[1])}
            for i, p, d, c, pv, co in zip(df["id_vehiculo"], oof, desv, lab, prob, coords)]
    publicar(engine, metricas, imp_reg, imp_clf, perfil, pred)
    pred_df = pd.DataFrame(pred)
    figuras(df, res_reg, gan_reg, imp_reg, y_te, p_te, perfil, lab, coords, cl_info, imp_clf, clf_res, gan_clf, pred_df)

    resumen = {"preparacion": prep, "regresion": {"resultados": res_reg, "ganador": gan_reg, "importancias": imp_reg.head(10).to_dict("records")},
               "agrupamiento": {**cl_info, "perfil": perfil.reset_index().to_dict("records")},
               "clasificacion": {"resultados": clf_res, "ganador": gan_clf, "base_mayoritaria": base, "datos": clf_n,
                                 "importancias": imp_clf.head(10).to_dict("records")},
               "alertas": pred_df["a"].value_counts().to_dict()}
    (RAIZ / "resultados.json").write_text(json.dumps(resumen, indent=2, ensure_ascii=False, default=float), encoding="utf-8")
    print(json.dumps(resumen, indent=1, ensure_ascii=False, default=float))


def actualizar(engine):
    """Inferencia por lotes: puntúa solo los vehículos que aún no están en ml_predicciones (sin reentrenar)."""
    reg = joblib.load(MOD / "regresion_precio.joblib"); clf = joblib.load(MOD / "clasificacion_venta.joblib")
    ag = joblib.load(MOD / "agrupamiento.joblib")
    df = cargar(engine)
    with engine.connect() as cx:
        hechos = {r[0] for r in cx.execute(text("SELECT id_vehiculo FROM ml_predicciones"))}
    nuevos = df[~df["id_vehiculo"].isin(hechos)].copy()
    if nuevos.empty:
        print("No hay vehículos nuevos por puntuar."); return
    nuevos["pred"] = reg.predict(nuevos[CAT + NUM])
    nuevos["precio_relativo"] = nuevos["precio"] / nuevos["pred"]
    nuevos["pv"] = clf.predict_proba(nuevos[CAT + NUM + ["precio_relativo", "precio"]])[:, 1]
    nuevos["cl"] = ag["kmeans"].predict(ag["scaler"].transform(nuevos[["precio", "edad", "kilometraje"]]))
    filas = [{"i": int(r.id_vehiculo), "p": round(float(r.pred), 2), "d": round(float((r.precio - r.pred) / r.pred * 100), 2),
              "a": alerta((r.precio - r.pred) / r.pred * 100), "c": int(r.cl), "pv": round(float(r.pv), 4), "x": None, "y": None}
             for r in nuevos.itertuples()]
    with engine.begin() as cx:
        cx.execute(text("""INSERT INTO ml_predicciones (id_vehiculo, precio_predicho, desviacion_pct, alerta, id_cluster, prob_venta, pca_x, pca_y)
                           VALUES (:i,:p,:d,:a,:c,:pv,:x,:y)"""), filas)
    print(f"Se puntuaron {len(filas)} vehículo(s) nuevo(s).")


if __name__ == "__main__":
    ap = argparse.ArgumentParser(); ap.add_argument("--actualizar", action="store_true")
    a = ap.parse_args()
    eng = create_engine(DB_URL)
    actualizar(eng) if a.actualizar else entrenar(eng)
