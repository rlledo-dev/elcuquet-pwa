# El Cuquet PWA 0.1.0

https://rlledo-dev.github.io/elcuquet-pwa/

Catálogo de pruebas en GitHub Pages. Sin pagos, carrito, pedidos ni escrituras a WooCommerce.

## Fuente y actualización

Solo `https://pruebas-app.elcuquet.net/wp-json/wc/store/v1/` mediante GET, sin secretos ni autenticación. La raíz de la API intermedia devuelve 403, pero sus rutas `/health` y `/v1/catalog` sí responden 200. Ni estas rutas ni la Store API devolvieron `Access-Control-Allow-Origin` al consultar con el origen de Pages; por ello GitHub Actions genera `catalog.json` automáticamente al desplegar y cada hora (sujeto a retrasos del planificador de GitHub). No es una conexión en tiempo real. La fecha de lectura aparece en pantalla. Si falla una actualización se conserva el despliegue anterior.

El script obtiene todas las páginas de productos, categorías y variaciones públicas. WooCommerce es la única fuente: no hay edición manual del catálogo. Imágenes referenciadas exclusivamente al dominio de pruebas. Logo original obtenido del encabezado de la tienda de pruebas; iconos derivados sin inventar marca.

## Desarrollo y despliegue

HTML, CSS y JavaScript sin dependencias de navegador. Python 3.12 + Pillow 11.3.0 para catálogo e iconos. `.github/workflows/pages.yml` prepara y publica `dist` usando GitHub Pages Actions. El contenido generado se aloja en Pages, no se incorpora al repositorio. `node --check app.js` y `node --check sw.js` verifican sintaxis.

Manifest con ámbito `/elcuquet-pwa/`; service worker limitado a ese ámbito, interfaz y último catálogo disponibles sin conexión después de la primera consulta. Las fotos remotas necesitan conexión. Los datos guardados mantienen fecha visible. Compartir en WhatsApp abre el compositor, nunca envía automáticamente.

## Pendientes

Prueba de instalación y navegación en Safari de un iPhone físico; compra y pagos fuera de alcance. Para datos en tiempo real habría que autorizar CORS del origen de Pages en el proxy de pruebas y verificar su origen WooCommerce antes de usarlo. No se ha modificado ninguna configuración de servidor, producto, stock ni tienda real. Los repositorios de iOS y Mi Refugio solo se consultan.

## Verificación del 23/11/2026

Despliegue GitHub Actions #2 completado correctamente. Página, JS, CSS, manifiesto, service worker, iconos y catálogo devuelven 200. Catálogo publicado: 192 productos, 42 categorías y 1.113 variaciones de los productos visibles. Origen comprobado: pruebas-app.elcuquet.net.

En Chrome, escritorio de 1080 px y vista móvil de 390 × 844: sin desbordamiento horizontal; logo e imágenes cargan; búsqueda «rosa vintage» devuelve un producto; búsqueda inexistente muestra estado vacío; categoría «Velas y bengalas» muestra 21 productos; ficha variable permite seleccionar números 1 y 2, muestra 0,00 € y 8,95 € respectivamente, de acuerdo con Store API. Enlace WhatsApp contiene la URL pública de la ficha y aviso de pruebas. No se envió ningún mensaje. Service worker listo, instrucciones de instalación visibles, sin errores/avisos de JavaScript en el recorrido. Revisión de patrones de secretos sin hallazgos; no se incorporaron credenciales.

Incidencia corregida: HTTP 429 en primera compilación por exceso de peticiones; variaciones agrupadas y consulta paginada con pausas y reintentos. La variante de pruebas a 0 € es un dato del origen, no un precio inventado ni un cambio aplicado a WooCommerce.

La instalación en Safari/iPhone físico y el modo avión en dispositivo no se han probado. La actualización horaria está programada, pero no se ha esperado a certificar una segunda ejecución por horario.

## Migración a Dinahosting (rama feature/dinahosting-app; pruebas en curso)

Destino previsto: https://pruebas-app.elcuquet.net/app/ (subdirectorio `dhstage/stage_1_www/app` de la tienda de pruebas). GitHub sigue siendo la fuente del código. La PWA antigua de GitHub Pages permanece publicada; su almacenamiento local no se transfiere al nuevo origen. El manifiesto y el service worker usan el ámbito relativo de cada alojamiento. El carrito local usa `elcuquet-cart-test-v1` y no se sincroniza entre dominios.

El workflow `.github/workflows/dinahosting.yml` valida JavaScript, JSON, versión, manifiesto, catálogo e imágenes; construye `dist` y lo envía por FTPS con certificado validado. Se ejecuta al actualizar `main`, cada hora para refrescar el catálogo y manualmente. Solo debe activarse después de crear en Dinahosting una cuenta FTPS restringida a `dhstage/stage_1_www/app` y configurar los secretos `FTPS_HOST`, `FTPS_USER` y `FTPS_PASSWORD` en el entorno GitHub `dinahosting-pruebas`. No use la cuenta FTP raíz. El workflow no borra archivos remotos; el aislamiento del usuario impide tocar WordPress. La salida de Actions registra validación, transferencia y comprobación HTTP de la versión.

Para restaurar una revisión anterior, ejecute manualmente el workflow con `restore_commit` igual a un SHA completo de 40 caracteres de una revisión del repositorio. El workflow construye esa revisión y comprueba la versión publicada. Como la sincronización no elimina archivos sobrantes, conviene revisar manualmente artefactos obsoletos cuando cambien nombres. No restaurar una revisión previa a este workflow sin revisar su compatibilidad.

En la nueva URL, «Finalizar compra» intenta transferir el carrito local a la sesión nativa de WooCommerce mediante Store API y abre el checkout de pruebas. Si ya existe un carrito WooCommerce, pide confirmación antes de sustituirlo. WooCommerce comprueba productos, variaciones, cantidades, precios y stock. El envío, la recogida y sus restricciones deben resolverse en el checkout de WooCommerce; la PWA no replica esas reglas. Si falla la transferencia, el carrito WooCommerce podría quedar parcialmente modificado; se muestra un aviso y se conserva el carrito local. El plugin El Cuquet PWA Cart Bridge 0.1.0 sigue activo en staging, pero solo admite el origen GitHub Pages y este flujo no lo usa. No se ha desactivado.

**Estado a 1/12/2026:** cuenta FTPS restringida a `/app/` y secretos del entorno configurados y comprobados mediante despliegue de la rama; versión 0.1.33 publicada en staging. El checkout real `/finalizar-compra/` recibió desde Safari móvil el pedido de prueba #4630 con producto simple y envío; método «Prueba de app — sin cobro», pedido «En espera», sin correo ni preparación. El acceso móvil temporal de un solo uso se desactivó. Validada también la transferencia de la variante Bengala número dorada 15 cm (número 2, 2,50 €), sin pedido adicional. Restricciones verificadas en staging para tarta gigante (#2181) y cirio liso (#2190), incluso en carritos mixtos; se corrigieron las clases de envío de la tarta y los cirios #2198, #2190 y #513. Pendientes: actualización automática desde main, restauración e instalación/modo avión en dispositivo. Consultar PR #1 para el detalle de las pruebas. El resumen de checkout de WordPress se ve estrecho en móvil; corrección visual aplazada por decisión del usuario. La rama `main` no está fusionada, por lo que su despliegue automático aún no está activado. No ejecutar pagos reales.

## Cierre de migración y producción (pendiente de autorización)

- Mantener PR #1 en borrador. No fusionar ni desplegar sin autorización expresa.
- Validar actualización y restauración en staging; la ejecución programada figura en el workflow de la rama, pero no está certificada tras la integración en main.
- Producción requiere configuración independiente de origen de catálogo, checkout, textos, FTPS y secretos; el código y workflow actuales apuntan exclusivamente a staging. Revisar plugin y clases de recogida en producción sin copiar la base de datos de pruebas. Validar Redsys mediante operación expresamente autorizada antes de abrir compras al público.
- La mejora CSS del resumen móvil queda aplazada y no bloquea la migración de alojamiento.

## Revisión de actualización y restauración — 1/12/2026

- El workflow de Dinahosting incorpora `validate_only` (activado por defecto en ejecuciones manuales). Valida la compilación sin transferencia FTPS ni comprobación HTTP de publicación. Para desplegar manualmente debe desmarcarse expresamente. La restauración admite únicamente commits antecesores del SHA de la ejecución y compatibles con las validaciones de la PWA.
- Tras una publicación, se comparan los SHA-256 de todos los archivos de `dist` con sus respuestas HTTP. Los cambios del workflow todavía no se han ejecutado ni certificado.
- Una restauración manual es temporal: una ejecución programada o un push a main puede sobrescribirla. Para una reversión duradera, preparar una reversión de código en main con autorización expresa y comprobar su despliegue. No ejecutar una restauración sin tener en cuenta los disparadores automáticos.
- `pages.yml` y `dinahosting.yml` comparten el horario de actualización; `scripts/publish_assets.py` todavía utiliza Pages como respaldo del catálogo y origen de logo/iconos. No retirar Pages hasta eliminar y probar esas dependencias. El refresco de la PWA abierta consulta el endpoint de catálogo cada minuto; esto no acredita que el origen regenere los datos cada minuto.

## Independencia de alojamiento — 1/12/2026

El generador actual selecciona el destino mediante `PWA_PUBLISH_TARGET` (por defecto `pages`, en el workflow Dinahosting `dinahosting`). Para Dinahosting consulta exclusivamente el endpoint de catálogo de staging y el respaldo en `/app/`, escoge el catálogo válido más reciente y recupera logo e iconos del propio `/app/`. Si no hay catálogo válido o faltan recursos gráficos válidos, falla antes del FTPS. No depende de Pages en esta revisión; una restauración de código anterior puede recuperar la dependencia histórica. El sitio Pages y su workflow se mantienen sin desactivar por ahora. La compilación requiere que los recursos de marca ya existan en el destino; para una instalación limpia o recuperación completa hay que disponer de una copia independiente de dichos archivos. Pendiente de ejecutar la validación sin publicación y comprobar disponibilidad y formato real de los recursos.

## 0.1.34 — ajuste del carrito móvil

El usuario confirma funcionamiento en iPhone de la 0.1.33 y aporta captura del botón del carrito solapado con la isla inferior. Se corrige su posición con un margen mínimo de 16 px y el área segura inferior. Pendiente de comprobación visual en dispositivo tras despliegue autorizado. No se modifica el checkout de WordPress. Las pruebas de compilación y recuperación local anteriores finalizaron correctamente (Actions 46712103348 y 46713776267); copia ZIP guardada en Drive según el usuario.

## Despliegue de 0.1.34 en staging — 1/12/2026

Autorizado expresamente por el usuario. GitHub Actions «Desplegar PWA en Dinahosting» #3, commit `91d74ed`, terminó correctamente según captura de Actions (1 min 39 s). El intento #2 falló por sintaxis YAML antes de transferir archivos; corregido en #3. Validación PR #5 también correcta. El disparador temporal por push a la rama feature se retiró después del despliegue. No se fusionó main. El usuario respondió OK tras las instrucciones para revisar el carrito; no hay captura posterior que permita certificar la separación visual exacta. La prueba de recuperación local y reconstrucción anterior pasó, pero no se ha realizado una restauración efectiva sobre el servidor. Copia de compilación 0.1.33 guardada en Drive según el usuario. Pendiente comprobar actualización automática desde main tras autorización, y preparar la configuración independiente de producción; el ajuste CSS del checkout WordPress sigue aplazado.
