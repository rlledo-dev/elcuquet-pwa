# Publicación de la PWA de producción (candidato)

Estado: preparado en `feature/production-readiness`, sin publicación real verificada. La rama `main` corresponde a pruebas y no dispara este workflow.

## Qué hace

`.github/workflows/deploy-production-pwa.yml` compila un paquete de catálogo real con compras desactivadas, comprueba sintaxis y recursos, y conserva un artefacto durante 30 días. Para publicar utiliza exclusivamente los secretos `FTP_SERVER`, `FTP_USERNAME` y `FTP_PASSWORD` del entorno `dinahosting-produccion`. La cuenta prevista es `pwa-real`, restringida a `www/pwa`. El script falla si puede entrar en `/wp-admin`.

Antes de sobrescribir, descarga a memoria los once archivos que va a modificar. No usa `mirror --delete`. Después compara por SHA-256 cada archivo servido en `https://elcuquet.net/pwa/` con el paquete. Si una subida o verificación falla, restaura los archivos anteriores y borra solo los nuevos que creó ese intento. Un corte abrupto del runner puede impedir esta reversión automática; por eso se conserva el artefacto y se debe comprobar la publicación.

El `icon-512.png` de pruebas llegó truncado el 8 de diciembre de 2026. El paquete reconstruye provisionalmente un PNG de 512 px desde el icono válido de 192 px; sustituirlo por el original de alta resolución cuando esté disponible.

## Publicación desde Chat con GitHub

La publicación por conector está diseñada como cambio explícito de `release/production.json` en la rama `feature/production-readiness`. Ese archivo **no existe aún**; crearlo o actualizarlo es el disparador. Su contenido debe ser:

```json
{"publish":true,"approved_commit":"SHA_COMPLETO_DEL_HEAD_ANTES_DEL_MARCADOR","version":"VERSION_DE_VERSION_JSON"}
```

El workflow comprueba que `approved_commit` sea exactamente el padre del commit que modifica el marcador y que `version` coincida con `version.json`; si no, falla antes de conectar por FTPS. Preparar el marcador únicamente después de revisar el diff, la versión y los secretos. Cualquier otro commit de la rama no publica producción. El disparador manual tiene `publish=false` por defecto y depende de que GitHub muestre el workflow en Actions.

## Comprobaciones pendientes

- Ejecutar una validación independiente del workflow nuevo sin publicar; la validación del PR solo comprobó los scripts y el paquete.
- Confirmar que los secretos de `dinahosting-produccion` corresponden a la cuenta restringida.
- Verificar reversión ante un fallo simulado y funcionamiento de la PWA publicada, sin activar compras.
- Comprobar una copia restaurable de WordPress de pruebas antes de actualizar WooCommerce 9.7.3. La cuenta actual no tiene acceso a UpdraftPlus; Jetpack Backup no ofrece copia para ese sitio.
- Confirmar que el conector WordPress publica las capacidades WooCommerce tras una actualización compatible; no asumir que instalar un plugin propio basta.

No fusionar ni crear el marcador de publicación solo porque la validación de código esté en verde.
