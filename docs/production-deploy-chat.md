# Publicación de la PWA de producción desde Chat

Estado verificado el 9 de diciembre de 2026: 0.1.37 publicada mediante [run 48252823073](https://github.com/rlledo-dev/elcuquet-pwa/actions/runs/48252823073), commit 9e6f115b75ec5d8e3c2d8b8b5f8690f1d829bfe3. Compras desactivadas. PR #2 abierto en borrador, sin fusionar. La rama main corresponde a pruebas.

## Fuente y compilación

El código y los estilos residen en GitHub. Los cuatro recursos gráficos reales se archivaron sin cambios desde 0.1.37 mediante run 48253745549 en assets/production-brand/, con SHA-256 e integridad comprobados. Los scripts de preparación y validación del PR usan estos recursos locales. El icono de 512 px es el actualmente publicado, no un nuevo original de alta resolución. WooCommerce sigue siendo la fuente del catálogo, cuyo snapshot se obtiene y valida mediante GET durante la compilación.

## Publicación explícita desde Chat

1. Cambiar código en feature/production-readiness e incrementar coherentemente la versión.
2. Revisar diferencias y comprobar la validación del PR. No fusionar main.
3. Obtener SHA completo de la cabecera validada.
4. Actualizar exclusivamente release/production.json con {"publish":true,"approved_commit":"SHA_COMPLETO_DEL_HEAD_ANTES_DEL_MARCADOR","version":"VERSION_DE_VERSION_JSON"}.
5. Comprobar workflow deploy-production-pwa.yml: autorización, compilación, artifact, FTPS y verificación HTTPS.

Los commits que no cambian el marcador no publican producción. La autorización del marcador exige el SHA exacto del padre y la versión de version.json. No utilizar el disparador manual para eludir esta autorización. El script comprueba la versión publicada para evitar regresiones. No habilitar compras ni fusionar el PR sin decisión expresa.

## Seguridad y restauración

Secretos FTP_SERVER, FTP_USERNAME, FTP_PASSWORD en entorno dinahosting-produccion; nunca mostrar ni introducir en código. Cuenta pwa-real con TLS y raíz restringida a www/pwa, sin acceso a wp-admin (run 48250390189). El script conserva en memoria los once archivos anteriores, publica sin borrado masivo y verifica SHA-256 por HTTPS. Intenta restaurar ante errores; un corte abrupto del runner puede impedirlo. Artefacto de publicación conservado 30 días. La restauración ante fallo simulado aún no está probada.

## Pendientes

- Validar la compilación con recursos versionados y comparar con 0.1.37 sin desplegar.
- Probar restauración de forma aislada y conservar copia durable anterior.
- Corregir por separado la dependencia de recursos de staging; no modificar main en esta fase.
- Confirmar copia restaurable de WordPress de pruebas antes de actualizar WooCommerce 9.7.3 (UpdraftPlus no accesible con la cuenta actual).
- Probar capacidades de escritura WooCommerce desde Chat. Jetpack no publica las operaciones necesarias actualmente.
- Mantener compras de PWA desactivadas.
