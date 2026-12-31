# Integración con la API de Jim Sports

Guía de funcionamiento y administración de la integración implementada en Deportes VAED.

## 1. Qué hace la integración

La integración permite incorporar productos de Jim Sports al catálogo de Lunar sin publicarlos directamente:

- Importar un producto concreto desde el panel.
- Descubrir automáticamente productos nuevos e importarlos como **borradores**.
- Importar nombre, descripción, marca, imágenes, variantes, referencias, EAN, stock y coste cuando la API lo proporciona.
- Avisar de las nuevas incorporaciones mediante el panel y correo electrónico.
- Actualizar periódicamente el stock de los productos vinculados.
- Comprobar la disponibilidad del proveedor antes de publicar desde el panel.

**No publica productos automáticamente, no fija el precio de venta y no envía pedidos a Jim Sports.**

No elimina los productos de prueba ni otros productos existentes en la tienda. La futura limpieza del catálogo de prueba requiere una operación separada y supervisada.

## 2. Conexión con el proveedor

El cliente utiliza `https://api.jimsports.com/v1/` y envía la clave en la cabecera HTTP `ClientAuth`.

La documentación facilitada por el proveedor está en <https://go.jimsports.com/api>.

| Recurso consultado | Uso |
| --- | --- |
| `products` | Identificadores del catálogo y detección de altas. |
| `product/{id}` | Datos del producto, variantes y disponibilidad para web. |
| `stock` | Existencias de productos simples y variantes. |
| `categories` y `category/{id}` | Selector de importación manual. |
| `brands` | Identificación de la marca. |
| `attributes` y `attribute_values` | Opciones de las variantes, como talla o color. |

Los identificadores del proveedor se guardan por separado de los identificadores locales. Para un producto sin variantes comerciales, Lunar crea igualmente una variante interna; el vínculo con Jim Sports utiliza la clave `simple`.

### Límites y caché

- El límite comunicado por Jim Sports es de **60 peticiones por minuto y por IP**.
- La aplicación limita sus propias consultas a 50 por ventana de 60 segundos para dejar margen.
- Otras aplicaciones que compartan la IP también pueden consumir el límite del proveedor.
- Las tareas automáticas esperan cuando agotan el cupo local; el selector manual puede mostrar un aviso para intentarlo más tarde.
- Categorías, marcas, atributos y valores se almacenan en caché durante una hora cuando se solicitan con esa duración. El selector manual conserva los detalles de producto durante cinco minutos.
- Las consultas HTTP tienen cinco segundos de tiempo máximo de conexión y treinta segundos de tiempo máximo de respuesta.

## 3. Configuración

Estas variables se configuran en el archivo privado `.env` del servidor:

```dotenv
JIM_SPORTS_API_KEY=CLAVE_FACILITADA_POR_JIM_SPORTS
JIM_SPORTS_AUTO_IMPORT=true
JIM_SPORTS_PRODUCT_TYPE=Stock
ORDER_NOTIFICATION_EMAIL=correo-de-avisos@example.com
```

Los valores de clave y correo anteriores son ejemplos: deben sustituirse en el servidor. **No guardar la clave real en este documento, en el repositorio ni en capturas o registros compartidos.**

| Variable | Significado |
| --- | --- |
| `JIM_SPORTS_API_KEY` | Clave de prueba o producción. Obligatoria para consultar la API. |
| `JIM_SPORTS_AUTO_IMPORT` | Activa o desactiva la importación automática. Por defecto está desactivada. |
| `JIM_SPORTS_PRODUCT_TYPE` | Nombre exacto de un tipo de producto existente y único en Lunar. Se eligió `Stock` para esta instalación. |
| `ORDER_NOTIFICATION_EMAIL` | Destinatario del correo de avisos; se comparte con los avisos de pedidos. |

También deben estar configurados el transporte de correo, la base de datos, la caché y el almacenamiento de imágenes. Debe existir una clase de impuestos predeterminada en Lunar.

Después de cambiar estas variables:

```bash
cd /var/www/sites/deportesvaed
runuser -u www-data -- php8.4 artisan config:clear --no-interaction
```

Los ejemplos de administración de esta guía se ejecutan como `root` en el servidor, utilizando `www-data` para ejecutar Laravel. En local se utiliza el ejecutable PHP correspondiente al entorno local.

## 4. Archivos y tablas

### Componentes principales

| Archivo | Responsabilidad |
| --- | --- |
| [app/Support/JimSportsClient.php](app/Support/JimSportsClient.php) | Conexión HTTP, autenticación, caché, límite de consultas y comprobación de cambio de clave. |
| [app/Support/JimSportsImport.php](app/Support/JimSportsImport.php) | Creación del producto, variantes, imágenes, opciones, costes y vínculos. |
| [app/Support/JimSportsCatalog.php](app/Support/JimSportsCatalog.php) | Descubrimiento automático, lotes, reintentos, resumen inicial y entrega de avisos. |
| [app/Support/JimSportsStock.php](app/Support/JimSportsStock.php) | Actualización del stock y retirada de productos no disponibles. |
| [app/Support/JimSportsProductsExtension.php](app/Support/JimSportsProductsExtension.php) | Acción de importación manual y columna de proveedor en el panel. |
| [app/Support/JimSportsProductStatusExtension.php](app/Support/JimSportsProductStatusExtension.php) | Validaciones antes de publicar desde el panel. |
| [app/Mail/JimSportsCatalogMail.php](app/Mail/JimSportsCatalogMail.php) | Correo de avisos. |
| [resources/views/mail/jim-sports-catalog.blade.php](resources/views/mail/jim-sports-catalog.blade.php) | Plantilla del correo. |
| [app/Providers/AppServiceProvider.php](app/Providers/AppServiceProvider.php) | Registro de extensiones y activación de notificaciones de base de datos en el panel. |
| [config/services.php](config/services.php) | Lectura de la configuración de entorno. |
| [routes/console.php](routes/console.php) | Comandos y programación de tareas. |

La ficha pública utiliza las imágenes de la variante seleccionada cuando existen y sanea el HTML de la descripción recibida: [app/Livewire/ProductPage.php](app/Livewire/ProductPage.php).

El coste utiliza el sistema de compra y márgenes de la tienda: [app/Support/PurchaseCost.php](app/Support/PurchaseCost.php), [app/Support/VariantProfitExtension.php](app/Support/VariantProfitExtension.php), [app/Livewire/Admin/VariantProfit.php](app/Livewire/Admin/VariantProfit.php) y [app/Livewire/Admin/ProductVariantsWidget.php](app/Livewire/Admin/ProductVariantsWidget.php).

### Tablas de control

| Tabla | Contenido |
| --- | --- |
| `jim_sports_variant_links` | Relación entre producto/variante de Jim Sports y variante local. Evita vínculos duplicados. |
| `jim_sports_catalog_state` | Huella de la clave y fecha de finalización de la primera revisión. |
| `jim_sports_catalog_items` | Estado, intentos y próxima revisión de cada identificador descubierto. |
| `jim_sports_catalog_alerts` | Avisos y estado independiente de entrega al panel y al correo. |
| `notifications` | Notificaciones de base de datos que muestra la campana del panel. |
| `variant_purchase_costs` | Coste local por variante, almacenado en céntimos; forma parte del sistema de costes de la tienda. |

Los productos, variantes, precios de venta, marcas, opciones e imágenes se guardan en las tablas habituales de Lunar y de la biblioteca de medios.

### Migraciones de la integración

1. [2026_12_29_161744_create_jim_sports_variant_links_table.php](database/migrations/2026_12_29_161744_create_jim_sports_variant_links_table.php).
2. [2026_12_29_172537_create_jim_sports_catalog_import_tables.php](database/migrations/2026_12_29_172537_create_jim_sports_catalog_import_tables.php).
3. [2026_12_29_172538_create_notifications_table.php](database/migrations/2026_12_29_172538_create_notifications_table.php).

Durante el despliegue se corrigió un error de MySQL: el nombre generado automáticamente para un índice superaba el máximo permitido. Ahora se utiliza `jim_sports_product_variant_unique`. La primera migración también comprueba y completa la estructura parcial conocida que pudo dejar aquel fallo, sin borrar la tabla; si encuentra una estructura inesperada, se detiene.

No hay que volver a ejecutar migraciones ya aplicadas ni borrar tablas para solventar ese error.

## 5. Importación manual

En el panel, entrar en **Catálogo > Productos > Importar de Jim Sports**:

1. Seleccionar una categoría del proveedor.
2. Seleccionar la página de resultados; cada página ofrece hasta cinco productos.
3. Seleccionar el producto y el tipo de producto local.
4. Confirmar la importación.

Algunas categorías padre no contienen productos directamente: hay que elegir una subcategoría. Durante las comprobaciones, Baloncesto (`1127`) no devolvía productos, mientras que su subcategoría Balones (`1128`) sí los devolvía. Los datos pueden cambiar.

La importación rechaza productos no disponibles para web, productos ya vinculados y referencias que ya existan como SKU, incluso si pertenecen a una variante eliminada lógicamente.

Las categorías del proveedor sirven para seleccionar productos: **no se convierten automáticamente en las colecciones de la tienda**. La columna **Proveedor sincronizado** identifica los productos vinculados a Jim Sports.

## 6. Importación automática de todo el catálogo

Con la importación activada, el scheduler ejecuta `jim-sports:import-catalog` cada minuto:

1. Comprueba configuración, tipo de producto y clave.
2. Intenta entregar avisos pendientes.
3. Consulta el listado de identificadores del proveedor y registra los desconocidos.
4. Procesa hasta **cinco productos por ejecución**, priorizando los pendientes.
5. Crea los productos vendibles como borradores, sin precio de venta.
6. Actualiza el estado de cada elemento y vuelve a intentar entregar avisos.

El proceso utiliza bloqueos para evitar ejecuciones simultáneas. Una ejecución puede durar más de un minuto por imágenes, consultas o espera del límite de API; por tanto, cinco por minuto es un máximo orientativo, no una velocidad garantizada. Una carga completa puede tardar muchas horas.

Las conversiones de imágenes de la **importación automática** se realizan dentro del propio lote, sin necesitar un trabajador de colas para esas conversiones.

### Estados del seguimiento

| Estado | Significado |
| --- | --- |
| `pending` | Pendiente de procesar. |
| `imported` | Importado o ya vinculado previamente. |
| `skipped` | No vendible porque tiene `web:false`; se vuelve a revisar al día siguiente. |
| `failed` | Error; se programa un reintento una hora después. El detalle se registra en los logs. |
| `absent` | El producto pendiente de procesar ya no aparece en el listado consultado. Si reaparece, puede volver a pendiente. |

El seguimiento no es una actualización completa de los productos existentes: un producto ya vinculado no se vuelve a importar. Borrarlo manualmente no garantiza que se recree, porque su estado puede seguir siendo `imported`.

## 7. Avisos y primera carga

Los avisos se muestran en la campana de los usuarios del panel marcados como administradores y se envían a `ORDER_NOTIFICATION_EMAIL`.

- La primera lista descubierta se marca como carga inicial.
- Cuando todos sus elementos tienen al menos un intento, se genera un resumen con importados, omitidos, retirados y errores.
- **«Carga inicial: revisada» no significa que no queden errores**: estos siguen pendientes de reintento.
- Las altas posteriores generan un aviso por cada producto importado.
- En el comportamiento actual, un producto inicial que falló y se importa mediante reintento después del resumen también genera un aviso individual. Esto explica los correos recibidos tras la primera carga; se decidió mantener este comportamiento.

En cada pasada de entrega se procesan hasta diez avisos del panel y diez correos. La entrega se intenta al comienzo y al final del lote. Los fallos del correo se reintentan a partir de quince minutos después; los del panel quedan pendientes para otra pasada. Los errores se registran sin deshacer productos ya importados.

No existe actualmente una variable exclusiva para silenciar los correos de Jim Sports. Desactivar la importación automática también detiene sus próximas entregas de avisos, pero no cancela correos ya aceptados por el proveedor de correo ni un lote que ya esté en marcha. Al reactivarla se retoman los avisos pendientes.

Puede haber un correo duplicado si el proveedor lo acepta y después falla el registro local de la entrega.

## 8. Coste de compra y precio de venta

**El campo `price` recibido de Jim Sports se trata como coste de compra, no como precio de venta.**

- Se guarda al importar, en `variant_purchase_costs`, convertido a céntimos.
- En productos simples se utiliza el precio del producto.
- En productos con variantes se utiliza el precio de cada variante.
- Si ese precio está vacío o es `null`, no se inventa un coste ni se sustituye por el precio general del producto.
- Cero es un valor admitido y se distingue de la ausencia de precio.
- Un precio no numérico o negativo provoca un error de importación.
- El coste se importa **una sola vez**. La sincronización de stock no lo actualiza.
- Los precios de venta se configuran manualmente en Lunar y no se sobrescriben con precios del proveedor.

El coste se consulta y edita en la sección **Precio de compra y margen** de la pantalla de precios correspondiente al producto o variante; también se utiliza en la gestión de variantes. Los importes de esa sección se presentan como importes sin IVA.

La muestra consultada durante las pruebas de veinte productos simples devolvió dieciocho precios positivos, uno a cero y uno sin precio. Por tanto, **la clave de prueba no devuelve todos los precios a cero**; esa muestra no garantiza el contenido del catálogo completo ni las condiciones comerciales de producción.

Si un coste no aparece en el panel, hay que comprobar por separado el precio recibido y su almacenamiento local. No se ha aplicado una recarga masiva de costes ni se debe sobrescribir un coste manual sin revisar antes el caso.

## 9. Revisión y publicación

Antes de publicar un producto importado:

1. Revisar nombre, descripción, imágenes, marca, opciones e impuestos.
2. Asignar las colecciones y demás configuración comercial que corresponda.
3. Revisar el coste y fijar los precios de venta de todas las variantes.
4. Publicarlo desde el panel.

La validación de publicación del panel exige que todas las variantes pertenezcan al mismo producto de Jim Sports y tengan vínculos completos. También comprueba:

- Precio de venta positivo para cada variante en la moneda predeterminada, sin grupo de clientes y para cantidad mínima uno.
- Presencia del producto en el catálogo del proveedor.
- Disponibilidad `web:true`.
- Existencia de las variantes vinculadas en la respuesta actual.

Si no puede consultar al proveedor, impide la publicación y muestra un error. No debe eludirse esta validación modificando directamente el estado en la base de datos.

## 10. Sincronización de stock

El scheduler programa `jim-sports:sync-stock` cada **quince minutos**, sin solaparse con otra ejecución del mismo comando.

- Solo modifica variantes vinculadas a Jim Sports, no productos independientes de otros proveedores.
- Actualiza existencias tanto de borradores como de publicados.
- Consulta el listado general de productos y el feed de stock.
- Para productos publicados también consulta el detalle y comprueba `web` y las variantes.
- Los borradores reciben el stock general; la comprobación individual se realiza antes de publicarlos.
- Un producto retirado del catálogo o un publicado con `web:false` pasa a borrador y queda sin stock.
- Una variante ausente del feed queda sin stock y se registra una advertencia.
- Una variante retirada de un producto publicado queda sin stock.
- Los valores negativos se convierten en cero y los decimales se redondean hacia abajo.
- Las variantes vinculadas se configuran para compra solo con existencias (`in_stock`), sin pedidos pendientes de stock (`backorder=0`).

Si una sincronización falla o recibe datos inválidos, el mecanismo de protección deja **todas las variantes vinculadas sin stock** y propaga el error. Una sincronización correcta posterior puede recuperar sus existencias.

Si un producto retirado vuelve a estar disponible, no se publica de nuevo automáticamente: debe revisarse y publicarse manualmente.

Con muchos productos publicados, la comprobación individual puede durar más de quince minutos. El intervalo programado **no garantiza que cada producto se revise completamente cada quince minutos**.

No se actualizan automáticamente nombres, descripciones, imágenes, costes ni opciones de productos ya importados. Tampoco se incorporan nuevas variantes a esos productos.

## 11. Comandos de uso habitual en el servidor

Ejecutar primero, en la misma sesión de terminal:

```bash
cd /var/www/sites/deportesvaed
```

### Consultar el estado de importación

```bash
runuser -u www-data -- php8.4 artisan jim-sports:catalog-status --no-interaction
```

Muestra si está activada, el estado de la primera revisión, los recuentos por estado y los avisos pendientes. No consulta la API, no importa y no entrega avisos.

### Ejecutar un lote inmediatamente

```bash
runuser -u www-data -- php8.4 artisan jim-sports:import-catalog --no-interaction
```

Procesa un lote de hasta cinco productos, **no todo el catálogo en una única ejecución**. Requiere `JIM_SPORTS_AUTO_IMPORT=true`. También puede entregar avisos pendientes.

### Actualizar el stock inmediatamente

```bash
runuser -u www-data -- php8.4 artisan jim-sports:sync-stock --no-interaction
```

No importa productos nuevos. El mensaje de variantes sincronizadas cuenta los vínculos procesados; no significa que todas esas variantes hayan cambiado de stock.

### Ver tareas programadas

```bash
runuser -u www-data -- php8.4 artisan schedule:list --no-interaction
```

Debe mostrar la importación cada minuto y el stock cada quince minutos. Que aparezcan en la lista no demuestra que el cron esté funcionando.

### Cron necesario

El cron del usuario `www-data` debe ejecutar Laravel cada minuto. Ejemplo de entrada en su crontab:

```cron
* * * * * cd /var/www/sites/deportesvaed && /usr/bin/php8.4 artisan schedule:run >> /var/www/sites/deportesvaed/storage/logs/scheduler.log 2>&1
```

Comprobar la ruta del ejecutable en el servidor antes de usarla. Esta entrada es para el crontab de usuario, no para copiarla directamente a `/etc/crontab`. Si ya existe una entrada equivalente, **no duplicarla**. El directorio del log debe permitir escritura a `www-data`; supervisar y rotar ese archivo.

Sin cron, no se importan altas ni se actualiza el stock automáticamente.

## 12. Pausar y reanudar

### Pausar la importación automática

Cambiar en `.env`:

```dotenv
JIM_SPORTS_AUTO_IMPORT=false
```

Después:

```bash
runuser -u www-data -- php8.4 artisan config:clear --no-interaction
```

Esto impide futuros lotes automáticos, pero **no interrumpe el que ya esté ejecutándose**, no desactiva la importación manual y no detiene la tarea de stock. No requiere poner la tienda en mantenimiento.

Para comprobar si queda una importación en ejecución:

```bash
ps -eo pid,etimes,args | grep '[a]rtisan jim-sports:import-catalog'
```

Es preferible dejar terminar el lote. Si se está ejecutando manualmente en primer plano, `Ctrl+C` lo interrumpe, pero una interrupción puede dejar bloqueos temporales o archivos de imágenes pendientes de revisión. No lanzar otro proceso en paralelo ni borrar bloqueos mientras siga habiendo uno activo. El bloqueo propio de catálogo tiene una duración máxima de dos horas.

### Reanudar

Volver a `JIM_SPORTS_AUTO_IMPORT=true` y ejecutar `config:clear` como antes. El scheduler retoma el estado guardado; no empieza de cero ni duplica los productos vinculados. Opcionalmente, ejecutar un lote manual para no esperar al siguiente minuto.

No hay una variable específica de pausa del stock. No retirar el cron general para detener solo Jim Sports: también ejecuta otras tareas de la tienda.

## 13. Despliegue por FTP

Para una instalación nueva de la integración:

1. Hacer copia de seguridad de base de datos y archivos de imágenes.
2. Subir el código de la integración manteniendo su estructura de carpetas. No sobrescribir el `.env` del servidor con el local.
3. Configurar las variables privadas, inicialmente con `JIM_SPORTS_AUTO_IMPORT=false`.
4. Limpiar la configuración y aplicar las tres migraciones de la integración.
5. Comprobar tipo de producto, impuestos, correo, almacenamiento y cron.
6. Activar la importación cuando se quiera iniciar la carga.

Desde el directorio del proyecto, las migraciones pueden aplicarse de forma dirigida:

```bash
runuser -u www-data -- php8.4 artisan migrate --path=database/migrations/2026_12_29_161744_create_jim_sports_variant_links_table.php --force --no-interaction
runuser -u www-data -- php8.4 artisan migrate --path=database/migrations/2026_12_29_172537_create_jim_sports_catalog_import_tables.php --force --no-interaction
runuser -u www-data -- php8.4 artisan migrate --path=database/migrations/2026_12_29_172538_create_notifications_table.php --force --no-interaction
```

`--force` permite ejecutar la migración en producción: revisar la copia de seguridad y el entorno antes de usarlo. Estos comandos no sustituyen las migraciones necesarias de la aplicación base.

Tras actualizar plantillas puede limpiarse la caché de vistas:

```bash
runuser -u www-data -- php8.4 artisan view:clear --no-interaction
```

**Si la integración ya está desplegada y las migraciones están aplicadas, no es necesario repetir su instalación para utilizarla ni para consultar esta guía.**

## 14. Cambio de prueba a producción

La clave de prueba utiliza la misma API, pero sus datos no deben considerarse existencias o condiciones reales para vender.

El catálogo automático queda asociado a una huella SHA-256 de la clave inicial. Si se cambia la clave sin preparar el catálogo:

- La importación se bloquea para no mezclar los dos conjuntos de datos.
- La sincronización de stock detecta el cambio, falla y deja sin existencias las variantes vinculadas.
- Los productos anteriores **no se borran**.

La transición acordada consiste en borrar de forma supervisada los datos de prueba y volver a cargar con la clave real. **Todavía no existe un comando de limpieza automática específico.**

Antes del cambio hay que pausar la importación, controlar la tarea de stock y los procesos activos, hacer copia de seguridad e identificar productos, vínculos, imágenes y estado de importación de prueba. Si ya hay pedidos u otras referencias, la limpieza debe respetarlas. Después se prepara la configuración real y se verifica una importación antes de reactivar todo.

No basta con cambiar la clave o borrar solo la tabla de estado. No utilizar `migrate:fresh`, vaciar tablas generales ni eliminar productos de otros proveedores para realizar esta transición.

## 15. Problemas habituales

| Síntoma | Qué revisar |
| --- | --- |
| El selector de productos está vacío | Elegir una subcategoría con productos y comprobar la página seleccionada. |
| No aparecen altas nuevas | Activación, caché de configuración, nombre exacto del tipo, cron, estado y logs. |
| Hay elementos con error | Revisar el identificador de proveedor y la excepción del log. Los reintentos se programan una hora después. |
| Llegan correos individuales tras el resumen inicial | Pueden ser productos iniciales recuperados tras fallar; es el comportamiento actual. |
| No llegan correos | Destinatario, transporte de correo, avisos pendientes y logs. No hay un worker de correo de Jim Sports separado: entrega el propio lote. |
| No aparecen avisos en la campana | Debe haber usuarios marcados como administradores; comprobar migración de notificaciones y avisos pendientes. |
| El stock queda a cero de forma generalizada | Revisar errores de API, límite de peticiones, datos inválidos o cambio de clave. No forzar stock manual como sustituto de corregir el fallo. |
| El producto no se puede publicar | Revisar precio base de todas las variantes, vínculos, disponibilidad y acceso a la API. |
| No se puede iniciar otro lote | Comprobar procesos activos y bloqueos; no lanzar ejecuciones paralelas ni vaciar toda la caché como primera medida. |
| Un producto ya importado no recibe una nueva talla o imagen | La integración no actualiza la estructura ni el contenido de productos existentes. |
| Un coste no aparece o vale cero | Diferenciar precio ausente, cero y positivo en API y base de datos. El coste no se resincroniza con el stock. |

Revisar el canal de logs configurado en Laravel, habitualmente dentro de `storage/logs`. Los errores de importación incluyen `supplier_product_id`; los de entrega incluyen el identificador del aviso. No compartir logs completos sin revisar antes si contienen información sensible.

## 16. Pruebas y límites comerciales

La integración dispone de pruebas en:

- [tests/Feature/JimSportsIntegrationTest.php](tests/Feature/JimSportsIntegrationTest.php).
- [tests/Feature/JimSportsAutomaticImportTest.php](tests/Feature/JimSportsAutomaticImportTest.php).
- [tests/Feature/StorefrontTest.php](tests/Feature/StorefrontTest.php), para comportamiento relacionado del escaparate y costes.

Para ejecutarlas en el entorno local de desarrollo:

```bash
php -d memory_limit=512M vendor/bin/phpunit tests/Feature/JimSportsIntegrationTest.php tests/Feature/JimSportsAutomaticImportTest.php tests/Feature/StorefrontTest.php
```

No ejecutar pruebas en el servidor contra la base de datos real de la tienda. Las pruebas automatizadas no sustituyen la comprobación con el proveedor y con la configuración real del servidor.

Limitaciones importantes:

- La sincronización no reserva mercancía en Jim Sports y no evita sobreventas entre actualizaciones.
- Si el scheduler deja de funcionar, el stock puede quedar desactualizado sin que se detecte un fallo de API.
- Los pedidos al proveedor se tramitan por separado; según la información facilitada, Jim Sports no permite crearlos actualmente mediante esta API.
- Hay que confirmar con Jim Sports los impuestos, tarifas, condiciones comerciales y derechos de uso de imágenes antes de publicar.
- Mantener productos como borradores permite elegir qué vender, pero los borradores y sus imágenes también consumen espacio de base de datos y disco.
