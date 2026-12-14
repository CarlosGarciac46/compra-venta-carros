#!/usr/bin/env python3
"""
Generador del seeder (database/seed.sql) para el sistema de compra y venta de carros.

Produce datos sintéticos pero realistas (precio coherente con marca, año y kilometraje;
ciudades de Ecuador; cédulas con dígito verificador válido; placas únicas, etc.).
Es determinista (semilla fija): siempre genera el mismo archivo.

Uso:   python database/generar_seed.py
Salida: database/seed.sql   (no hace falta Python para importar el .sql en WAMP)
"""
import random
from datetime import datetime, timedelta
from pathlib import Path

random.seed(2026)

N_USUARIOS = 260
N_VEHICULOS = 800
HOY = datetime(2026, 12, 6, 12, 0, 0)

# --------------------------------------------------------------------------
# Catálogo: marca -> (país, [(modelo, tipo, precio_nuevo_aprox_USD)])
# --------------------------------------------------------------------------
CATALOGO = {
    "Chevrolet": ("Estados Unidos", [("Spark", "hatchback", 14500), ("Sail", "sedan", 17000), ("Onix", "sedan", 20500),
                                     ("D-Max", "pickup", 33000), ("Tracker", "suv", 26000), ("Captiva", "suv", 29000),
                                     ("Grand Vitara", "suv", 28500)]),
    "Kia": ("Corea del Sur", [("Rio", "sedan", 19500), ("Picanto", "hatchback", 16500), ("Sportage", "suv", 35000),
                              ("Sorento", "suv", 45000), ("Cerato", "sedan", 24000), ("Soul", "suv", 25000)]),
    "Hyundai": ("Corea del Sur", [("Accent", "sedan", 18500), ("Tucson", "suv", 36000), ("Santa Fe", "suv", 46000),
                                  ("Elantra", "sedan", 26000), ("Creta", "suv", 27500), ("Grand i10", "hatchback", 15500)]),
    "Toyota": ("Japón", [("Yaris", "sedan", 20500), ("Corolla", "sedan", 27000), ("Hilux", "pickup", 40000),
                         ("Fortuner", "suv", 52000), ("RAV4", "suv", 42000), ("Prado", "suv", 78000)]),
    "Nissan": ("Japón", [("Versa", "sedan", 19500), ("Sentra", "sedan", 24000), ("Kicks", "suv", 25500),
                         ("Frontier", "pickup", 38000), ("X-Trail", "suv", 40000)]),
    "Mazda": ("Japón", [("Mazda 2", "sedan", 20500), ("Mazda 3", "sedan", 28500), ("CX-5", "suv", 40000),
                        ("CX-30", "suv", 34000), ("BT-50", "pickup", 38500)]),
    "Ford": ("Estados Unidos", [("Fiesta", "hatchback", 17500), ("Escape", "suv", 33000), ("Explorer", "suv", 55000),
                                ("Ranger", "pickup", 38000), ("EcoSport", "suv", 23500)]),
    "Volkswagen": ("Alemania", [("Gol", "hatchback", 15500), ("Polo", "hatchback", 21000), ("Jetta", "sedan", 27500),
                                ("Tiguan", "suv", 41000), ("Amarok", "pickup", 45000)]),
    "Suzuki": ("Japón", [("Alto", "hatchback", 12500), ("Swift", "hatchback", 17500), ("Vitara", "suv", 26500),
                         ("Jimny", "suv", 27500)]),
    "Honda": ("Japón", [("Civic", "sedan", 29500), ("Accord", "sedan", 36000), ("CR-V", "suv", 40000), ("HR-V", "suv", 32000)]),
    "Renault": ("Francia", [("Kwid", "hatchback", 13500), ("Sandero", "hatchback", 17000), ("Logan", "sedan", 17500),
                            ("Duster", "suv", 24500)]),
    "Mitsubishi": ("Japón", [("L200", "pickup", 37000), ("Outlander", "suv", 38500), ("ASX", "suv", 29000)]),
    "Peugeot": ("Francia", [("208", "hatchback", 22500), ("2008", "suv", 29000), ("Partner", "van", 26000)]),
    "Jeep": ("Estados Unidos", [("Compass", "suv", 39000), ("Wrangler", "suv", 62000)]),
    "Great Wall": ("China", [("Wingle 7", "pickup", 28500), ("Haval H6", "suv", 33000)]),
}
# Factor de reventa de cada marca (reputación de valor)
FACTOR_MARCA = {"Toyota": 1.08, "Mazda": 1.02, "Honda": 1.04, "Suzuki": 1.0, "Chevrolet": 0.96, "Kia": 0.98,
                "Hyundai": 0.98, "Nissan": 0.97, "Ford": 0.95, "Volkswagen": 0.95, "Renault": 0.90,
                "Mitsubishi": 0.97, "Peugeot": 0.88, "Jeep": 1.0, "Great Wall": 0.85}

def slug_color(c):
    """Nombre de color sin acentos ni mayúsculas (Marrón -> marron) para la URL de la imagen."""
    return c.lower().replace("ó", "o").replace("á", "a").replace("é", "e").replace("í", "i").replace("ú", "u")


NOMBRES = ["Carlos", "Juan", "Luis", "Pedro", "Jorge", "Andrés", "Diego", "Kevin", "Marco", "Fernando", "José",
           "Miguel", "Santiago", "Daniel", "Cristian", "Byron", "Washington", "Henry", "Edison", "Wilson",
           "María", "Ana", "Carmen", "Gabriela", "Verónica", "Daniela", "Paola", "Karen", "Lucía", "Sofía",
           "Andrea", "Mónica", "Jessica", "Patricia", "Johanna", "Nathaly", "Rosa", "Elena", "Alexandra", "Mayra"]
APELLIDOS = ["García", "Cano", "Romero", "Otoya", "Molina", "Mecías", "Zambrano", "Cedeño", "Mero", "Delgado",
             "Loor", "Intriago", "Vera", "Alcívar", "Macías", "Pincay", "Bravo", "Moreira", "Cevallos", "Párraga",
             "Rodríguez", "Pérez", "Gómez", "Torres", "Vásquez", "Castro", "Reyes", "Mendoza", "Ruiz", "Salazar",
             "Aguirre", "Chávez", "Ortiz", "Proaño", "Andrade", "Villacís", "Cabrera", "Espinoza", "Naranjo", "Guerrero"]
CIUDADES = [("Quito", "P", 20), ("Guayaquil", "G", 18), ("Cuenca", "A", 8), ("Manta", "M", 8), ("Portoviejo", "M", 7),
            ("El Carmen", "M", 7), ("Santo Domingo", "J", 7), ("Ambato", "T", 5), ("Loja", "L", 4), ("Machala", "O", 5),
            ("Esmeraldas", "E", 3), ("Riobamba", "H", 3), ("Chone", "M", 3), ("Ibarra", "I", 2)]
PROV_CEDULA = {"Quito": "17", "Guayaquil": "09", "Cuenca": "01", "Manta": "13", "Portoviejo": "13", "El Carmen": "13",
               "Santo Domingo": "23", "Ambato": "18", "Loja": "11", "Machala": "07", "Esmeraldas": "08",
               "Riobamba": "06", "Chone": "13", "Ibarra": "10"}
COLORES = ["Blanco", "Negro", "Gris", "Plata", "Rojo", "Azul", "Verde", "Beige", "Marrón", "Naranja"]
PESOS_COLOR = [30, 22, 15, 14, 7, 6, 2, 2, 1, 1]
METODOS = ["efectivo", "transferencia", "credito", "cheque"]
PESOS_METODO = [20, 45, 30, 5]
DOMINIOS = ["gmail.com", "hotmail.com", "outlook.com", "yahoo.com", "uleam.edu.ec"]
EXTRAS = ["Único dueño", "Mantenimientos al día en concesionario", "Papeles al día", "Matrícula pagada",
          "Recién revisado", "Llantas nuevas", "Aire acondicionado", "Cámara de reversa", "Vidrios eléctricos",
          "Sin choques", "Negociable", "Se recibe vehículo en parte de pago", "Excelente estado"]


def q(s):
    """Escapa texto para SQL."""
    return "'" + str(s).replace("\\", "\\\\").replace("'", "''") + "'"


def sin_tildes(s):
    tabla = str.maketrans("áéíóúñÁÉÍÓÚÑ", "aeiounAEIOUN")
    return s.translate(tabla).lower().replace(" ", "").replace("-", "")


def dt(d):
    return d.strftime("%Y-%m-%d %H:%M:%S")


def cedula_valida(prov):
    """Cédula ecuatoriana con dígito verificador (módulo 10)."""
    while True:
        base = prov + str(random.randint(0, 5)) + "".join(str(random.randint(0, 9)) for _ in range(6))
        total = 0
        for i, ch in enumerate(base):
            v = int(ch) * (2 if i % 2 == 0 else 1)
            total += v - 9 if v > 9 else v
        dv = (10 - total % 10) % 10
        return base + str(dv)


def inserts(tabla, columnas, filas, lote=200):
    out = []
    for i in range(0, len(filas), lote):
        trozo = filas[i:i + lote]
        out.append(f"INSERT INTO {tabla} ({', '.join(columnas)}) VALUES\n" +
                   ",\n".join("  (" + ", ".join(f) + ")" for f in trozo) + ";\n")
    return "\n".join(out)


def main():
    sql = ["-- =====================================================================",
           "-- SEEDER: carga masiva inicial (generado por database/generar_seed.py)",
           "-- Importar DESPUÉS de schema.sql",
           "-- =====================================================================",
           "USE compraventa_carros;", "SET NAMES utf8mb4;", "SET FOREIGN_KEY_CHECKS = 0;", ""]

    # ---------------- Marcas y modelos ----------------
    marcas_rows, modelos_rows, modelo_info = [], [], {}
    id_marca = id_modelo = 0
    for marca, (pais, modelos) in CATALOGO.items():
        id_marca += 1
        marcas_rows.append([str(id_marca), q(marca), q(pais)])
        for nombre, tipo, precio in modelos:
            id_modelo += 1
            modelos_rows.append([str(id_modelo), str(id_marca), q(nombre), q(tipo)])
            modelo_info[id_modelo] = (marca, nombre, tipo, precio)
    sql.append(inserts("marcas", ["id_marca", "nombre", "pais_origen"], marcas_rows))
    sql.append(inserts("modelos", ["id_modelo", "id_marca", "nombre", "tipo"], modelos_rows))

    # ---------------- Usuarios ----------------
    usuarios, usados_ced, usados_mail = [], set(), set()
    ciudades_pesos = [c[2] for c in CIUDADES]
    for uid in range(1, N_USUARIOS + 1):
        nombre = random.choice(NOMBRES)
        apellido = f"{random.choice(APELLIDOS)} {random.choice(APELLIDOS)}"
        ciudad = random.choices(CIUDADES, weights=ciudades_pesos)[0][0]
        while True:
            ced = cedula_valida(PROV_CEDULA[ciudad])
            if ced not in usados_ced:
                usados_ced.add(ced)
                break
        base_mail = f"{sin_tildes(nombre)}.{sin_tildes(apellido.split()[0])}{uid}"
        email = f"{base_mail}@{random.choice(DOMINIOS)}"
        assert email not in usados_mail
        usados_mail.add(email)
        tel = "09" + "".join(str(random.randint(0, 9)) for _ in range(8))
        rol = random.choices(["comprador", "vendedor", "ambos"], weights=[30, 40, 30])[0]
        activo = 1 if random.random() > 0.04 else 0
        reg = datetime(2023, 1, 1) + timedelta(seconds=random.randint(0, int((HOY - timedelta(days=30) - datetime(2023, 1, 1)).total_seconds())))
        usuarios.append(dict(id=uid, rol=rol, activo=activo, reg=reg, ciudad=ciudad))
        usuarios[-1]["row"] = [str(uid), q(nombre), q(apellido), q(ced), q(email), q(tel), q(ciudad), q(rol), str(activo), q(dt(reg))]
    sql.append(inserts("usuarios", ["id_usuario", "nombre", "apellido", "cedula", "email", "telefono", "ciudad", "rol", "activo", "fecha_registro"],
                       [u["row"] for u in usuarios]))

    vendedores = [u for u in usuarios if u["rol"] in ("vendedor", "ambos") and u["activo"]]
    compradores = [u for u in usuarios if u["rol"] in ("comprador", "ambos") and u["activo"]]

    # ---------------- Vehículos ----------------
    ANIO_ACTUAL = 2026
    letras_prov = {c[0]: c[1] for c in CIUDADES}
    placas = set()
    vehiculos, fotos = [], []
    id_foto = 0
    for vid in range(1, N_VEHICULOS + 1):
        vend = random.choice(vendedores)
        mid = random.randint(1, id_modelo)
        marca, mnombre, tipo, nuevo = modelo_info[mid]
        anio = min(ANIO_ACTUAL + 1, max(2005, int(random.triangular(2005, ANIO_ACTUAL + 1, 2020))))
        edad = max(0, ANIO_ACTUAL - anio)
        km = 0 if anio >= ANIO_ACTUAL + 1 else int(edad * random.uniform(7000, 17000) + random.uniform(500, 6000))
        if anio >= ANIO_ACTUAL:
            km = min(km, random.randint(100, 12000))
        km = min(km, 400000)
        dep = max(0.22, 0.89 ** edad)
        ajuste_km = 1 - min(0.18, km / 1_000_000)
        precio = nuevo * dep * ajuste_km * FACTOR_MARCA[marca] * random.uniform(0.90, 1.10)
        precio = max(2500, round(precio / 50) * 50)
        if tipo in ("pickup", "suv") and marca != "Jeep":
            comb = random.choices(["diesel", "gasolina", "hibrido"], weights=[55, 40, 5])[0]
        else:
            comb = random.choices(["gasolina", "hibrido", "electrico"], weights=[93, 5, 2])[0]
        if marca == "Toyota" and tipo != "pickup" and anio >= 2016 and random.random() < 0.18:
            comb = "hibrido"
        trans = "automatica" if (anio >= 2019 and random.random() < 0.6) or tipo == "suv" and random.random() < 0.4 else \
                random.choices(["manual", "automatica"], weights=[65, 35])[0]
        while True:
            placa = f"{letras_prov[vend['ciudad']]}{random.choice('ABCDEFGHIJKLMNOPQRSTUVWXYZ')}{random.choice('ABCDEFGHIJKLMNOPQRSTUVWXYZ')}-{random.randint(1000, 9999)}"
            if placa not in placas:
                placas.add(placa)
                break
        estado = random.choices(["disponible", "reservado", "vendido"], weights=[58, 8, 34])[0]
        pub_min = max(vend["reg"], datetime(2024, 1, 1))
        pub = pub_min + timedelta(seconds=random.randint(0, int((HOY - timedelta(days=20) - pub_min).total_seconds())))
        desc = f"{marca} {mnombre} {anio}, {km:,} km. ".replace(",", ".") + ". ".join(random.sample(EXTRAS, 3)) + "."
        color = random.choices(COLORES, weights=PESOS_COLOR)[0]
        vehiculos.append(dict(id=vid, vend=vend, estado=estado, precio=precio, pub=pub))
        vehiculos[-1]["row"] = [str(vid), str(vend["id"]), str(mid), q(placa), str(anio), f"{precio:.2f}", str(km),
                                q(color), q(trans), q(comb), q(estado),
                                q(vend["ciudad"]), q(desc), q(dt(pub))]
        for n in range(random.randint(1, 3)):
            id_foto += 1
            # Imagen de un carro del mismo tipo y color (public/auto.php); v=1 principal, 2 y 3 vistas alternas
            fotos.append([str(id_foto), str(vid), q(f"auto.php?t={tipo}&c={slug_color(color)}&v={n + 1}"), "1" if n == 0 else "0"])
    sql.append(inserts("vehiculos", ["id_vehiculo", "id_vendedor", "id_modelo", "placa", "anio", "precio", "kilometraje", "color",
                                      "transmision", "combustible", "estado", "ciudad", "descripcion", "fecha_publicacion"],
                       [v["row"] for v in vehiculos]))
    sql.append(inserts("fotos_vehiculo", ["id_foto", "id_vehiculo", "url", "es_principal"], fotos))

    # ---------------- Transacciones ----------------
    # vendido -> 1 completada | reservado -> 1 pendiente | algunos disponibles tienen una cancelada previa
    trans, id_t = [], 0
    for v in vehiculos:
        casos = []
        if v["estado"] == "vendido":
            casos.append("completada")
        elif v["estado"] == "reservado":
            casos.append("pendiente")
        elif random.random() < 0.06:
            casos.append("cancelada")
        for est in casos:
            comp = random.choice([c for c in compradores if c["id"] != v["vend"]["id"]])
            precio = max(1000, round(v["precio"] * random.uniform(0.88, 1.0) / 50) * 50)
            f_min = v["pub"] + timedelta(days=1)
            f_max = min(HOY, f_min + timedelta(days=90))
            fecha = f_min + timedelta(seconds=random.randint(0, max(1, int((f_max - f_min).total_seconds()))))
            id_t += 1
            trans.append([str(id_t), str(v["id"]), str(comp["id"]), f"{precio:.2f}",
                          q(random.choices(METODOS, weights=PESOS_METODO)[0]), q(est), q(dt(fecha))])
    sql.append(inserts("transacciones", ["id_transaccion", "id_vehiculo", "id_comprador", "precio_final", "metodo_pago", "estado", "fecha_transaccion"], trans))

    sql.append("SET FOREIGN_KEY_CHECKS = 1;\n")
    total = len(marcas_rows) + len(modelos_rows) + len(usuarios) + len(vehiculos) + len(fotos) + len(trans)
    sql.append(f"-- Total de registros cargados: {total}")
    sql.append(f"-- marcas={len(marcas_rows)} modelos={len(modelos_rows)} usuarios={len(usuarios)} vehiculos={len(vehiculos)} fotos={len(fotos)} transacciones={len(trans)}")

    destino = Path(__file__).with_name("seed.sql")
    destino.write_text("\n".join(sql) + "\n", encoding="utf-8")
    print(f"OK -> {destino}  | total registros: {total}")
    print(f"marcas={len(marcas_rows)} modelos={len(modelos_rows)} usuarios={len(usuarios)} vehiculos={len(vehiculos)} fotos={len(fotos)} transacciones={len(trans)}")


if __name__ == "__main__":
    main()
