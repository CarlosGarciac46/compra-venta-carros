// Validación y ayudas del lado del cliente
document.addEventListener('DOMContentLoaded', () => {
  // Modelos dependientes de la marca (formulario de vehículos)
  const marca = document.getElementById('sel-marca');
  const modelo = document.getElementById('sel-modelo');
  if (marca && modelo) {
    const opciones = Array.from(modelo.querySelectorAll('option[data-marca]'));
    const filtrar = () => {
      const actual = modelo.value;
      modelo.innerHTML = '<option value="">' + (marca.value ? '— Selecciona —' : '— Selecciona marca primero —') + '</option>';
      opciones.filter(o => o.dataset.marca === marca.value).forEach(o => modelo.appendChild(o));
      if (actual && Array.from(modelo.options).some(o => o.value === actual)) modelo.value = actual;
    };
    marca.addEventListener('change', () => { modelo.value = ''; filtrar(); });
    filtrar();
  }

  // Sugiere el precio del vehículo al elegirlo en una transacción
  const veh = document.getElementById('sel-vehiculo');
  const pf = document.getElementById('precio-final');
  if (veh && pf && !veh.disabled) {
    veh.addEventListener('change', () => {
      const p = veh.selectedOptions[0]?.dataset.precio;
      if (p && !pf.value) pf.value = p;
    });
  }

  // Placa en mayúsculas mientras se escribe
  const placa = document.querySelector('input[name="placa"]');
  if (placa) placa.addEventListener('input', () => { placa.value = placa.value.toUpperCase(); });
});
