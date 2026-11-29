# Clima ContraPlano

Bloque de clima para el sitio **contraplano.cl** (WordPress). Se instala como un fragmento de código
con el plugin *Code Snippets*, sin agregar otro plugin.

## Qué hace

- Muestra la temperatura de **16 ciudades** de Chile, de Arica a Punta Arenas.
- Entrega el **pronóstico de las próximas 12 horas** con la probabilidad de lluvia.
- Cambia el **fondo del panel según el clima** de la ciudad elegida (soleado, nublado, lluvia,
  tormenta, nieve y noche).
- Se integra como un ítem del **menú de navegación** (escritorio y menú móvil). Si no encuentra el
  menú, muestra un botón flotante.
- Recuerda la última ciudad elegida por el visitante en su navegador.

## Cómo funciona

1. `cp_clima_datos()` consulta la API de [Open-Meteo](https://open-meteo.com/) en una sola llamada
   y guarda el resultado 30 minutos (transient de WordPress).
2. `cp_clima_flotante()` dibuja el HTML, el CSS y el JavaScript del bloque en el pie de la página
   (`wp_footer`).

## Instalación

1. En WordPress: **Fragmentos de código > Añadir fragmento**, tipo **PHP**, ubicación
   **Ejecutar en todas partes**.
2. Pegar el contenido de `clima-contraplano.php` **sin la línea `<?php`**.
3. **Guardar y activar**, y luego **LiteSpeed Cache > Purgar todo**.

## Configuración rápida

| Qué cambiar | Dónde |
|---|---|
| Ciudades | `cp_clima_localidades()` (nombre y coordenadas) |
| Ciudad por defecto | variable `$principal` |
| Horas de pronóstico | `forecast_hours=12` en la URL de la API |
| Duración de la caché | `30 * MINUTE_IN_SECONDS` |
| Velocidad de las flechas | `dt*0.06` en el JavaScript |
| Colores de cada clima | listas `$temas` (día) y `$noches` (noche) |

## Datos y licencia

Datos meteorológicos de [Open-Meteo.com](https://open-meteo.com/) (licencia CC BY 4.0).
La API gratuita es solo para uso **no comercial**: antes de usarla en producción hay que confirmar
si el sitio requiere un plan de pago.

## Autor

Práctica Profesional, Ingeniería en Informática, Duoc UC. Centro de práctica: ContraPlano.
