# El Cuquet PWA — preparación de producción

Base: 0.1.34, main ccb6a2f. Despliegue automático Dinahosting de pruebas #4 y Pages #178 correctos según captura del usuario. La ejecución horaria y restauración efectiva siguen sin certificarse. No publicar producción sin autorización.

## Bloqueos antes de programar la configuración definitiva

- Comprobar por GET si el endpoint `/wp-json/elcuquet-pwa/v1/catalog` existe en elcuquet.net, su esquema, origen, fecha y paginación. Confirmar plugin que lo sirve. No sustituir automáticamente por Store API sin comprobar variaciones.
- Contrastar categorías y fotos reales: los seis IDs y URLs de portada están fijados a staging en app.js; no extrapolar IDs a producción. Usar categoría dinámica o mapa verificado de producción.
- Confirmar ruta nativa de checkout, Store API, cookies, Nonce y reglas de transporte en producción sin crear pedidos. Revisar plugin restriccion-envio-helio y clases de tarta #2181 y cirios #2198, #2190, #513 por identidad del producto, no asumir IDs iguales.
- Verificar Redsys y precios/impuestos. Primera compra real solo con autorización específica.
- Preparar copia de seguridad de WordPress y recursos gráficos de la PWA. No copiar base de datos de staging sobre producción.

## Arquitectura propuesta

- Mantener main y workflow actual exclusivamente para staging y Pages. Crear configuración de compilación explícita de producción; prohibir que un paquete de producción contenga URLs de staging o catálogo de pruebas. Checkout de producción deshabilitado inicialmente.
- Usar un workflow independiente de producción, solo manual, con entorno protegido `dinahosting-produccion`, secretos FTPS separados, cuenta confinada a `/app/` del dominio real y verificación de destino. Nunca habilitar por push ni horario hasta aceptación explícita. Validación sin publicación por defecto.
- Probar artefacto con catálogo real y recursos oficiales antes de subir. Mantener textos de prepublicación hasta autorización de apertura comercial. Verificar instalación, actualización, carrito, recogida, pago y reversión. No retirar Pages sin decisión expresa.

## Criterio de aceptación

Catálogo exclusivamente real, ningún dato de staging, imágenes correctas, cuenta FTPS aislada, checkout y Redsys verificados, aprobación de publicación. Mantener registro de commits, resultados y rollback. La corrección CSS del resumen de checkout sigue aplazada.

## Auditoría pública de producción — 2/12/2026

Actions #3, run 46838355992, job 143312310989: catálogo específico `/wp-json/elcuquet-pwa/v1/catalog` HTTP 404; Store API de productos HTTP 200, total 209; categorías HTTP 200, 42 resultados, ninguna imagen asignada según respuesta; checkout GET HTTP 200 con redirección al carrito vacío (no acredita pago). Categoría #69 Celebraciones especiales, #38 Tarta de chuches raíz, #65 Solo recogida en tienda con 24 productos. No se ha comprobado el plugin de transporte ni clases en producción. Antes de decidir entre instalar el endpoint propio o usar Store API nativa, localizar código original del endpoint, comparar su esquema y revisar seguridad/paginación/variaciones. No se han efectuado escrituras en WooCommerce.

## Plugin PWA Sync recuperado

Versión original 1.0.2 archivada en `wordpress/pwa-sync-el-cuquet/pwa-sync-el-cuquet.php`. Blob Git dd799394e0761ea02b4b3f0fde52c3e4f248ed32. Usa home_url(), Store API y variaciones, paginación, bloqueo temporal, cron e invalidación por cambios. Endpoint GET público; revisar campos devueltos (incluidas extensions), origen CORS, publicación de productos/variaciones y rendimiento del cron antes de instalar. No se ha instalado en producción. El plugin Cart Bridge 0.1.0 en staging es otro componente y requiere recuperar y auditar su código original; no asumir que el puente admite producción. El acceso WordPress de producción por Jetpack sigue bloqueado por permisos de cuenta.

## Validación de PWA Sync 1.0.3 — 3/12/2026

Candidato separado del original en wordpress-candidates/. Workflow 47154973884 correcto: sintaxis PHP, compilación aislada, contrato simulado de productos y variaciones, ZIP. Usuario instaló manualmente el ZIP exclusivamente en staging; conector confirmó versión 1.0.3 activa. Captura de administración: sincronización manual 17:04:13 UTC correcta, 228 productos, 44 categorías, 1731 variaciones; último intento automático 17:00:33 UTC correcto, próximo evento 17:02:53 vencido en captura, DISABLE_WP_CRON=true, sin bloqueo. Revisión estática app.js: no depende de extensions; falta prueba visual de selección de variante, precio y carrito. No certificar cron futuro ni instalar en producción todavía. Producción sin cambios.

## Zonas de transporte en producción — 3/12/2026

Confirmadas mediante capturas de administración de producción: Sant Cugat del Vallès Recogida Local ID 5 (Barcelona, CP 08172, 08173, 08174, 08179); Península Ibérica ID 4. Ambas muestran envío estándar, gratuito y recogida local. Los IDs coinciden con el plugin original 2.0: no cambiar reglas ni IDs. Pendiente comprobar versión activa del plugin y clase de envío productos-recogida-en-tienda en producción, asignaciones de productos y condiciones de importe antes de apertura. No se modificó producción.

Captura adicional de producción 3/12/2026: plugin Restricción Envío Productos Hinchados con Helio versión 2.0 activo. No reinstalar ni modificar por coincidencia de versión e IDs; identidad exacta del código y asignaciones de clase a productos aún no verificadas.

## Foto Optimizer 1.0.0 — revisión 3/12/2026

Usuario indica ausencia en producción. Código original revisado: genera tamaños WebP 640 y 800 únicamente durante generación de metadatos de adjuntos WebP 1200x1200; no incluye migración masiva ni hook de activación que regenere imágenes. Modifica miniaturas WooCommerce y selección de imagen de galería si existe tamaño optimizado; expone campo REST de medios de solo lectura. No es requisito para arrancar PWA: app.js admite srcset, thumbnail y src existentes del mismo dominio. Decisión propuesta: aplazar instalación y regeneración masiva hasta verificar catálogo real y necesidades de rendimiento. Mantener original archivado. No se modificó producción.

Actualización posterior 3/12/2026: usuario decidió instalar Foto Optimizer en producción y confirmó instalación manual. Activación y versión exacta no verificadas independientemente por falta de acceso del conector. No ejecutar regeneración masiva. Esta decisión sustituye el aplazamiento anterior.

## Instalación de plugins y sincronización de producción — 3/12/2026

Capturas del usuario confirman Foto Optimizer 1.0.0 activo, PWA Sync 1.0.3 activo y Restricción Envío 2.0 activo. PWA Sync administración: sincronización manual 17:34:15 UTC ok, 209 productos, 42 categorías, 1664 variaciones. Última automática 17:32:11 UTC ok; siguiente evento 17:36:43 UTC; heartbeat 17:34:09 UTC; registro de programación correcto, DISABLE_WP_CRON=false, sin bloqueo. Se ha modificado producción exclusivamente mediante las instalaciones manuales autorizadas; no se ha desplegado PWA ni habilitado checkout. Pendiente verificar públicamente el JSON y su esquema/origen, recursos gráficos, diferencias de categorías y productos, prueba visual de staging aún no confirmada, y validar paquete completo antes de publicar. No afirmar continuidad futura del cron a partir de una sola captura.

## Paquete de producción y preparación FTPS — 3/12/2026

Workflow 47164692543 correcto; artefacto 15755936189 production-preview-complete. Catálogo público real actualizado 17:37:32 UTC: 209 productos con imagen local, 42 categorías sin imagen propia, 1134 variantes anidadas y ningún producto variable sin detalles. Diferencia frente al contador del plugin (1664) pendiente de auditoría 47164968760. Recursos gráficos recuperados del despliegue de staging y verificados; ningún catálogo staging incluido. Checkout eliminado de la vista previa. No publicar todavía.

Procedimiento de alojamiento: crear directorio /app/ únicamente bajo raíz documental de elcuquet.net, comprobar si ya existe y respaldar contenido si procede; crear cuenta FTPS exclusiva confinada al directorio; comprobar aislamiento antes de transferir. Guardar credenciales solo en secretos de entorno GitHub separados de staging. Preparar workflow manual protegido con verificación de destino y confirmación explícita. No habilitar sincronización destructiva ni borrado remoto. Antes de apertura, validar instalación móvil, imágenes, categorías, variaciones, carrito, transporte y Redsys; conservar rollback. No se ha creado cuenta ni publicado aplicación.

## Auditoría detallada de variaciones y categorías — 3/12/2026

Workflow 47164968760, job 144462433105, completado correctamente. Producción: 1664 filas de variación públicas, 530 con padre ausente del catálogo, 1134 vinculadas a padres variables presentes; 0 diferencias de IDs entre variaciones declaradas y detalles anidados. Staging: 1731 filas, 618 con padre ausente, 1113 vinculadas, 0 diferencias. No atribuir ausencia de padres a borrador/privado sin verificar. No borrar variantes. Categorías: producción 42, staging 44. Renombres candidatos conservando slug histórico de #69: #69 Celebraciones especiales → Montajes completos; #35 Detalles personalizados → Regalos personalizados; #37 Especialidades con chuches → Chuches y dulces. Staging tiene #85 Alquiler de máquinas, #86 Tartas, #87 Decoración de fiestas; crear con IDs asignados por WooCommerce, no forzar IDs. Producción tiene #19 Novedades no presente en staging: conservar hasta decisión expresa. Reubicaciones por slug/identidad: bajo #35, bolsa-yute, bolsas-algodon, cirios, elige-tu-diseno, personalizacion, tarta-panales, tazas, varios-modelos; bajo #37, brochetas y tarta-de-chuches; bajo #26, formas-foil, globos-happy-birthday, latex, montajes-con-globos; bajo nueva Decoración de fiestas, banners-y-flecos, cubiertos, decoracion-mesa, decoracion-sala, guirnaldas-y-banderines, manteles, pajitas-papel, platos, servilletas, vasos, velas-y-bengalas. Mantener Piñatas bajo Decoración sala. No copiar asignaciones de productos, imágenes o slugs sin revisión; no modificar producción sin autorización. Ambas tiendas devuelven imágenes de categoría null: portadas staging están implementadas en app.js mediante URLs fijas, no son imágenes nativas de WooCommerce.

## Simulación de categorías — 3/12/2026

Workflow 47166032941 correcto. 42 categorías iniciales, 45 simuladas; {"create":3,"rename":3,"move":25}. Sin eliminaciones ni cambios de asignaciones de productos; categorías protegidas conservadas. La simulación solo usa GET y no realiza escrituras. Conservar slugs existentes; verificar enlaces jerárquicos y menús tras reubicar categorías, ya que el permalink completo puede cambiar. Próximo paso: aprobación del plan y aplicación controlada mediante administración de producción, con respaldo previo y revisión de posibles cambios concurrentes.

## Migración ejecutada en producción — 3/12/2026

Usuario confirmó ejecución manual del migrador tras revisar los 31 cambios. Workflow posterior 47169484567 correcto: consulta Store API con hide_empty=false devuelve 52 categorías, los 31 cambios coinciden con el plan, errores vacíos. Snapshot público 43 categorías, 209 productos, 1134 variantes vinculadas. Diferencia de conjuntos esperable al incluir categorías vacías en la consulta directa; 45 era estimación basada en categorías públicas, no recuento administrativo inicial. No se verificó identidad individual de todos los productos ni copia externa previa. Mantener respaldo del migrador. Próximo: comparar asignaciones de productos por identidad verificable y preparar portadas, sin copiar datos comerciales ni eliminar categorías.

## Decisión sobre asignaciones de tartas

Usuario rechazó duplicar los diez productos de Tarta de chuches en Tartas. Se cancela esa parte del plan de asignaciones; mantener Tarta de chuches bajo Chuches y dulces y dejar Tartas vacía hasta decisión posterior. No ejecutar migration/product-category-additions.json en bloque. Revisar individualmente las seis propuestas restantes, evitando asignaciones redundantes a categorías padre. Priorizar portadas y alojamiento PWA. No se ha confirmado ninguna escritura de asignaciones.

## Portadas de producción verificadas

Workflow 47188755832: las seis miniaturas nativas asignadas por el usuario devuelven URL HTTPS del dominio real. Alquiler de máquinas tiene portada pero no figura en el snapshot público. 209 productos y 1134 variantes vinculadas. Próximo: inventario de productos de staging sin correspondencia inequívoca y revisión de posibles borradores en producción antes de importar; excluir productos ficticios. No copiar datos comerciales automáticamente.

## Migración de productos y medios completada — 2026-12-04

Auditoría pública 47305965375: 244 productos publicados, 35 nuevos identificados, 78 asignaciones de imágenes en orden exacto, cero errores de galería o stock/reserva. Los 71 originales WebP optimizados fueron subidos manualmente. El CSV numérico de medios no funcionó; la asociación directa mediante ec-gallery-migration sí. Conservar backup ecgm_backup_v1 y no borrar duplicados sin verificar referencias. Pendiente comprobar snapshot PWA tras sincronización, retirar plugin temporal tras asegurar copia recuperable, solicitar precios a Aida, preparar FTPS de producción, checkout y Redsys. No se ha desplegado PWA de producción.
