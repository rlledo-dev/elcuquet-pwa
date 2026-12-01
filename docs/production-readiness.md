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
