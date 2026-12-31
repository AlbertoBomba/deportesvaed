<p align="center"><a href="https://laravel.com" target="_blank"><img src="https://raw.githubusercontent.com/laravel/art/master/logo-lockup/5%20SVG/2%20CMYK/1%20Full%20Color/laravel-logolockup-cmyk-red.svg" width="400" alt="Laravel Logo"></a></p>

<p align="center">
<a href="https://github.com/laravel/framework/actions"><img src="https://github.com/laravel/framework/workflows/tests/badge.svg" alt="Build Status"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/dt/laravel/framework" alt="Total Downloads"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/v/laravel/framework" alt="Latest Stable Version"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/l/laravel/framework" alt="License"></a>
</p>

## Escaparate de DeportesVaed

El front adapta [Lunar Livewire Starter Kit](https://github.com/lunarphp/livewire-starter-kit)
(revision `db4ad00a68c61f57290b5b3a2060c8bd801f867f`) a Laravel 13, Lunar 1.5,
Livewire 3 y Tailwind 4. Es una adaptacion local, no una dependencia actualizable
del starter. La atribucion y licencia estan en [LICENSE-LUNAR-STARTER](LICENSE-LUNAR-STARTER).

Incluye portada, colecciones, busqueda por nombre/SKU, ficha con variantes,
carrito y checkout de invitado con pago offline. El backoffice sigue en `/lunar`.
Las vistas iniciales mantienen el ingles del starter.

### Desarrollo

Ejecuta estos comandos en el entorno que tenga acceso a tu base de datos
configurada. La integracion no cambia esa conexion.

```sh
composer install
php artisan filament:assets --no-interaction
npm ci
npm run build
composer run dev
```

Configura `APP_NAME` en tu entorno para mostrar el nombre de la tienda.
Para desarrollo de estilos tambien puedes usar `npm run dev`.

Los correos utilizan `MAIL_FROM_NAME` como nombre del remitente (por defecto,
Deportes VAED) y `APP_URL` para el logotipo y los enlaces. Cuando WhatsApp esté
disponible, configura `MAIL_WHATSAPP_URL` con su enlace completo `https://wa.me/`
y el número internacional, sin signos ni espacios. Sin ese valor no se muestra.
Tras modificar la configuración en producción, limpia o regenera su caché y
reinicia los procesos de larga duración. Revisa los textos legales antes de publicar.

### Catalogo y checkout

- Utiliza los datos existentes: no ejecutes los seeders de la demo ni
  `migrate:fresh` sobre tu base de datos.
- Los productos deben estar publicados, tener URL por defecto y estar visibles
  en el canal y grupo de clientes de la sesion de Lunar. Las colecciones tambien
  deben tener URL y disponibilidad. Configura precios, moneda, impuestos,
  variantes, inventario e imagenes desde Lunar.
- La busqueda usa la base de datos; no requiere Meilisearch ni importar un indice.
- El checkout acepta transferencia bancaria y crea el pedido con pago offline
  pendiente. Configura `BANK_TRANSFER_ACCOUNT_HOLDER` y `BANK_TRANSFER_IBAN`
  en el entorno antes de aceptar pedidos; el cliente verá los datos, el importe
  y la referencia al confirmar. Comprueba la transferencia y actualiza el estado
  manualmente en Lunar. La confirmación del pedido incluye las instrucciones de
  transferencia; la confirmación de pago se envía al marcarlo como recibido.
- La tarjeta utiliza Stripe Checkout. Configura `STRIPE_SECRET_KEY`,
  `STRIPE_WEBHOOK_SECRET` y `STRIPE_TEST_MODE` según el entorno, y registra el
  webhook `/stripe/webhook` para `checkout.session.completed`. Comprueba primero
  el flujo completo en modo de pruebas.
- Los envios usan el complemento oficial `lunarphp/table-rate-shipping` y
  `ShippingManifest`. Por seguridad esta desactivado hasta preparar su base de
  datos: con la tienda en mantenimiento, configura
  `LUNAR_SHIPPING_TABLES_ENABLED=true`, ejecuta `php artisan config:clear` y
  despues `php artisan migrate --no-interaction` en el entorno que corresponda
  (en produccion, añade `--force` cuando estes preparado). Despues configura
  zonas, metodos y tarifas en el panel de Lunar;
  el personal necesita el permiso `shipping:manage`. No se crean tarifas por
  defecto: sin una tarifa aplicable no se puede finalizar un pedido fisico.
  Los productos digitales no requieren envio.
- La confirmacion solo muestra el ultimo pedido realizado desde esa sesion.
- El starter original es una demostracion. Antes de publicar, revisa metodos de
  envio, impuestos, pago, correos transaccionales y textos legales de tu tienda.

### Productos de Jim Sports

Consulta la [guía completa de integración con Jim Sports](INTEGRACION_JIM_SPORTS.md)
para conocer su funcionamiento, configuración, comandos del servidor, avisos,
sincronización de stock y transición de pruebas a producción.

Configura `JIM_SPORTS_API_KEY` en el entorno privado y ejecuta las migraciones
pendientes. No guardes la clave en el repositorio. La clave facilitada para pruebas
da acceso a datos de prueba; confirma con Jim Sports qué datos devuelve la clave
real antes de publicar productos. La API usa el mismo servicio, no un servidor
de pruebas separado.

En **Catálogo > Productos > Importar de Jim Sports**, selecciona una categoría
del proveedor, una página de hasta cinco resultados, un producto y su tipo en la
tienda. Solo se importa el producto elegido. Se crea como borrador con sus
variantes, marca, imágenes y stock; asigna sus colecciones y configura el precio
de venta de cada variante en Lunar antes de publicarlo. El coste suministrado se
guarda cuando existe; un precio de variante vacío no se sustituye por uno supuesto.
El coste se importa una sola vez: revísalo con el proveedor cuando cambie.
El panel exige precios positivos para todas las variantes y comprueba la
disponibilidad en Jim Sports al publicar.
La columna **Proveedor sincronizado** identifica los productos vinculados.

Para importar automáticamente el catálogo, configura en el entorno privado
`JIM_SPORTS_AUTO_IMPORT=true` y `JIM_SPORTS_PRODUCT_TYPE` con el nombre exacto de
un tipo de producto existente. El scheduler descubre productos y procesa hasta
cinco por ejecución, una vez por minuto y sin solaparse. La primera carga puede
tardar muchas horas. Las conversiones de imagen de la importación automática se
procesan en el propio lote, sin necesitar un trabajador de colas. Los productos vendibles se crean como borradores sin precio
de venta; los que tengan `web:false` se omiten y se revisan de nuevo al día
siguiente. No se eliminan productos locales. Un producto ya vinculado no se duplica.

Al finalizar la primera revisión se envía un resumen; después se avisa de cada
nuevo producto importado. Los avisos aparecen en la campana de los administradores
y se envían a `ORDER_NOTIFICATION_EMAIL`. Los avisos fallidos quedan pendientes de
reintento y los errores se registran; supervisa el correo y los registros. Un
fallo de entrega de correo puede causar un reenvío duplicado si ocurre después
de que el proveedor de correo lo haya aceptado. Consulta el avance con
`php artisan jim-sports:catalog-status`.

El catálogo queda asociado a la clave utilizada para la primera carga. Si se
cambia la clave, la importación automática se detiene para evitar mezclar datos;
la transición de prueba a producción requiere una limpieza y preparación
supervisadas. Cambiar la clave no elimina productos existentes.
La sincronización de stock bloquea las variantes vinculadas si detecta una clave
distinta, para impedir que los datos de otro catálogo activen su venta.

El scheduler ejecuta `jim-sports:sync-stock` cada 15 minutos. Solo modifica las
variantes vinculadas a Jim Sports, nunca los productos independientes de otros
proveedores ni sus precios. Consulta el listado de productos, el stock y el estado
`web` y las variantes de cada producto publicado. Los borradores reciben el stock
del listado general y se comprueban individualmente antes de publicarse. Un
producto publicado retirado o con `web:false` pasa a borrador; si vuelve a estar
disponible, revisa y publica el borrador manualmente. Las variantes retiradas de
productos publicados se quedan sin stock. Las nuevas variantes, descripciones e
imágenes no se actualizan automáticamente.

La API limita todas las peticiones de una misma IP a 60 por minuto. La aplicación
coordina sus propias consultas con un margen, pero otras aplicaciones en la misma
IP también consumen el cupo. Si hay muchos productos publicados, revisarlos puede
tardar más de 15 minutos; el intervalo no garantiza una comprobación completa
cada 15 minutos.

Si la API falla o devuelve datos inválidos, las variantes vinculadas quedan sin
stock hasta una sincronización correcta. Supervisa los errores del scheduler y
mantén activo el cron: si el scheduler deja de ejecutarse, el stock puede quedar
desactualizado. La sincronización no reserva existencias en Jim Sports y no evita
la sobreventa entre actualizaciones o pedidos; confirma la disponibilidad con el
proveedor. Los pedidos a Jim Sports deben tramitarse por separado. Comprueba con
el proveedor las condiciones de uso de imágenes y precios antes de publicar.

### Personalización de prendas

Tras desplegar el código, instala los atributos de Lunar en la base de datos
del entorno correspondiente y limpia la configuración almacenada en caché:

```sh
php artisan db:seed --class=ProductPersonalizationSeeder --force --no-interaction
php artisan config:clear --no-interaction
```

El seeder es repetible y asigna los atributos a los tipos de producto existentes.
Si se crea otro tipo, ejecuta el seeder de nuevo o asigna los atributos de
personalización a ese tipo desde Lunar. En la edición de cada producto, activa
solo las opciones disponibles en la sección **Personalización**.

El cliente puede seleccionar nombre, número y sponsor en la espalda; escudo y
sponsor en el frontal; y cada manga. Las imágenes de escudo y sponsors son
opcionales, en PNG o JPG de menos de 12 MB, con vista previa tras la carga; para diseños de mangas o archivos mayores
debe contactar con la tienda. Las observaciones quedan asociadas a la línea del
pedido. Todas las unidades de una línea llevan la misma personalización.
En productos personalizables el cliente debe añadir al menos una prenda a la
lista. Si el producto tiene una opción de variante llamada **Color**, primero
puede elegir un color y la lista mostrará solo sus variantes. Las miniaturas
usan las imágenes asociadas a las variantes en Lunar. Al cambiar de color se
vacía la lista, pero se conservan las opciones, imágenes y observaciones comunes.
Cada prenda conserva su propia talla, nombre y dorsal.
Antes de añadirlas se muestra un importe estimado sin IVA ni descuentos; el
cliente puede ir al catálogo para seguir comprando o tramitar la compra.

Cada zona seleccionada cuesta 2 € por prenda antes de impuestos, con independencia
del número de opciones de esa zona. Los descuentos del producto se aplican también
al recargo. Esta función requiere moneda EUR y precios configurados sin impuestos
incluidos (`LUNAR_STORE_INCLUSIVE_OF_TAX=false`).

Las imágenes se guardan en el disco privado `local`, bajo
`storage/app/private/personalizations`; el personal con permiso para gestionar
pedidos puede descargarlas desde la línea del pedido y eliminarlas manualmente
una vez confirmado el pedido.
Los archivos de carritos abandonados no tienen purga automática. Asegúrate de
que el almacenamiento es persistente y de que los límites de subida de PHP y del
servidor web permiten imágenes de menos de 12 MB y el tamaño adicional de la petición.

### Presupuestos de diseños propios

En productos personalizables, **Subir mi diseño** sustituye el formulario de
personalización y la compra por una solicitud de presupuesto. El cliente indica
nombre, correo, teléfono, descripción, tallas y unidades del color seleccionado.
Puede adjuntar de 1 a 8 imágenes PNG/JPG de menos de 12 MB cada una, añadirlas en
varias cargas sin perder las anteriores, previsualizarlas y quitarlas individualmente.
Una carga inválida conserva las imágenes anteriores y debe corregirse o descartarse
antes de enviar. Puede solicitar hasta 100 prendas. La solicitud guarda el producto y sus variantes, sin crear un
carrito ni un pedido.

En Lunar, **Ventas > Presupuestos** permite revisar solicitudes, descargar
imágenes privadas, marcar en revisión, cerrar y enviar o reenviar presupuestos.
El acceso requiere el permiso existente `sales:manage-orders`.
También permite guardar y editar borradores creados desde el panel, con variantes
buscadas por nombre o SKU, precios unitarios sin IVA, portes sin IVA y un único porcentaje
de IVA. Utiliza **Enviar presupuesto** para enviar el enlace privado al cliente.
El flujo de solicitudes de diseño anterior sigue disponible.

Para solicitudes de diseño, al enviar introduce el importe final con IVA y envío incluidos, el porcentaje
de IVA aplicable al presupuesto completo y las condiciones del diseño/entrega.
No se suma el IVA al importe introducido. El envío se incluye en el precio
presupuestado, sin un recargo de transporte independiente.

En ambos casos, el cliente recibe un enlace privado para consultar el estado, aceptar o
rechazar. Quien tenga ese enlace puede gestionar el presupuesto: no lo publiques
ni lo compartas. Al aceptar, el cliente proporciona una dirección común de envío
y facturación. En el flujo de diseño se crea un pedido Lunar por el importe exacto
acordado, pendiente de transferencia. Sus líneas reparten el importe y el IVA entre las prendas,
conservando los céntimos. No se aplican precios de catálogo ni descuentos al
presupuesto. Se comprueban las existencias al aceptar; solicitar presupuesto no
reserva stock. El carrito habitual del cliente no se modifica.
Las revisiones anteriores no pueden aceptarse y repetir la aceptación no crea
otro pedido. Para comprobar el pago y gestionar el envío, abre el pedido desde
el presupuesto y actualiza su estado en Lunar; el cliente lo verá en su enlace.

Los presupuestos manuales permiten transferencia, tarjeta o pago compartido.
En transferencia y tarjeta individual se crea el pedido al aceptar. Stripe
confirma el pago con el webhook, no con la simple vuelta del navegador.
En pago compartido, el cliente indica participantes y plazo; el total se divide
en partes iguales y los céntimos sobrantes se asignan a las primeras partes.
El enlace **Estado de pagos** se puede compartir: muestra números de participación
pero no el nombre ni los datos del cliente. El enlace privado muestra qué nombre
corresponde a cada número. Cada pago con tarjeta debe ser de al menos 0,50 €.
Al confirmar cada participación, VAED registra un correo para el pagador y otro
para el organizador; si comparten dirección, se envía uno solo. El correo del
organizador muestra el estado de todas las participaciones en el momento del
envío. Estos avisos no se generan para pagos que ya estaban registrados antes de
activar esta función.

El pedido compartido se crea solo después de confirmar todos los pagos. No se
reserva stock. Si vence el plazo, llega una confirmación tardía o falta stock,
el presupuesto queda en **Pagos en revisión** y se conserva el registro de los
pagos; no se efectúan devoluciones automáticas. El personal puede registrar un
pago manual desde Lunar, siempre que no exista una sesión de Stripe sin resolver
para esa participación. **Detalle de pagos** muestra los intentos y el motivo de
revisión. Las sesiones caducadas solo se sustituyen después de comprobar en
Stripe que han caducado sin pago. Si se introduce otro correo, el usuario puede
confirmar el cierre de la sesión anterior; solo se abre una nueva cuando Stripe
confirma que la anterior está caducada y sin pagar. Los intentos cuyo resultado
no se puede confirmar requieren revisión manual. Los avisos administrativos requieren
`QUOTE_ALERT_EMAIL`; sin este dato no se aceptan pagos de presupuestos con tarjeta.
Las revisiones no se reanudan automáticamente: resuélvelas manualmente en Stripe
y Lunar. Los nombres de participantes y los intentos de pago permanecen en la
base de datos; define un plazo de conservación y un procedimiento de eliminación.

Si todavía no se ha aplicado la migración de pagos de presupuestos, aplícala
antes de la migración de correos indicada más abajo:

```sh
php8.4 artisan migrate --path=database/migrations/2026_12_23_140901_create_manual_quote_payments.php --force --no-interaction
php8.4 artisan optimize:clear --no-interaction
```

Configura el scheduler para ejecutar `php8.4 artisan schedule:run` cada minuto
desde el directorio de la aplicación. La tarea `quotes:check-payments` detecta
vencimientos e intentos sin resolver y registra los avisos para `QUOTE_ALERT_EMAIL`.
También consulta las sesiones Stripe caducadas para recuperar confirmaciones de
pago que todavía no hayan llegado mediante webhook. La tarea
`confirmations:send` envía estos avisos y los reintenta si fallan.
Supervisa los errores del scheduler y del correo. No ejecutes una migración en producción
sin una copia de seguridad y sin comprobar antes el entorno.

Al completar el checkout, la confirmación del pedido se registra junto con el
pedido de transferencia autorizado o la sesión de Stripe creada. Las
confirmaciones de pedido y pago se guardan en la base de datos y la tarea
`confirmations:send` las envía cada minuto. El pago con tarjeta se confirma
únicamente tras recibir y validar el webhook de Stripe; el de transferencia,
cuando el personal cambia el pedido a **Pago recibido**. El pedido compartido
se confirma al completar todas las participaciones. Si falla un envío programado,
se registra el error y se vuelve a intentar después de cinco minutos. También se
reintenta la confirmación inicial de una solicitud de diseño si falló al enviarse.
Supervisa el scheduler y los registros: la aceptación por el proveedor no garantiza
la entrega, y un fallo tras la aceptación puede causar un correo duplicado.
Solo se generan confirmaciones para operaciones nuevas, no para pedidos anteriores.
Cada compra nueva desde la web registra además un aviso interno independiente
dirigido a `ORDER_NOTIFICATION_EMAIL` (por defecto, `gestion@vaed.es`). Incluye el
método y estado del pago, productos, cantidades, SKU, total, contacto del cliente
y dirección completa de envío. Se reintenta si falla y no se envía un segundo aviso
interno cuando se confirma el pago.
Antes de activar esta versión, haz una copia de seguridad y ejecuta la migración
pendiente en el entorno correcto; después comprueba el scheduler y el correo real.

Configura `APP_URL` con el dominio público correcto, un transportador de correo
real y los datos de transferencia bancaria. No se requiere un worker de colas:
las confirmaciones, presupuestos, avisos internos y mensajes de estado usan el
scheduler. Al enviar un presupuesto el panel indica que está pendiente; la fecha
de envío se actualiza cuando el proveedor lo acepta. Si falla, se reintenta
después de cinco minutos. Al reenviar un presupuesto que ya está pendiente no
se crea otro correo duplicado. Si se modifica el presupuesto antes del envío,
se cancela la versión anterior.
Al cambiar el estado de un pedido, el personal puede seleccionar sus correos de
contacto, añadir otro destinatario y escribir un mensaje; sin destinatarios no se
envía un aviso de estado. En cambios masivos puede elegirse el correo principal
de cada pedido. La confirmación automática de pago sigue siendo independiente.
Los destinatarios y mensajes de estado quedan guardados en la base de datos:
aplica la política de acceso y conservación de datos de la tienda.

Antes de activar estos cambios, tras una copia de seguridad, ejecuta:

```sh
php8.4 artisan migrate --path=database/migrations/2026_12_25_183455_add_payload_to_customer_confirmation_emails_table.php --force --no-interaction
php8.4 artisan optimize:clear --no-interaction
```

Comprueba que `confirmations:send` aparece en `schedule:list` y que el cron de
`schedule:run` funciona cada minuto. El scheduler no sustituye la configuración
de entregabilidad: verifica SPF, DKIM y DMARC del dominio, así como rebotes y
reputación del proveedor.
Los transportes `log` y `array` no envían correo; tampoco utilices un transporte
compuesto que los incluya como respaldo para presupuestos. Si usas SMTP, configura
en el `.env` del servidor `MAIL_MAILER=smtp` y los valores `MAIL_HOST`, `MAIL_PORT`,
`MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_SCHEME` y `MAIL_FROM_ADDRESS` que facilite
tu proveedor. Si usas Amazon SES, instala las dependencias del `composer.lock`,
configura `MAIL_MAILER=ses`, `AWS_DEFAULT_REGION`, `MAIL_FROM_ADDRESS` y las
credenciales `AWS_ACCESS_KEY_ID` y `AWS_SECRET_ACCESS_KEY` o un rol de IAM.
Verifica el remitente en SES. Si la cuenta sigue en el sandbox de SES, también
debes verificar los destinatarios o solicitar acceso de producción.
No compartas las credenciales ni las subas al repositorio. Después
ejecuta `php8.4 artisan config:clear --no-interaction` y usa **Reenviar correo**
en el presupuesto. La aceptación del mensaje por el servidor no garantiza su
entrega final: comprueba también la bandeja de spam y posibles rebotes. Las fechas
de envío guardadas antes de esta corrección pueden ser incorrectas.
En producción, añade `ORDER_NOTIFICATION_EMAIL=gestion@vaed.es` al `.env` si
quieres fijar otro destinatario y limpia la caché de configuración tras subir
los archivos.
Configura PHP con `upload_max_filesize=12M` y `post_max_size=128M`, y el servidor
web para aceptar esas peticiones: hasta 8 imágenes suman casi 96 MB más su
sobrecarga. Una imagen de exactamente 12 MB no se admite. El límite temporal
predeterminado de Livewire 3 es de 12 MB; si lo has personalizado, no lo dejes
por debajo de ese tamaño. Los diseños se guardan en `storage/app/private/design-quotes`;
no tienen borrado automático. Define un plazo de conservación y un procedimiento
de eliminación acorde con tu política de privacidad antes de publicarlo.

### Validacion

```sh
php artisan test --compact
npm run build
```

Las pruebas usan SQLite en memoria y no modifican el catalogo real.

## About Laravel

Laravel is a web application framework with expressive, elegant syntax. We believe development must be an enjoyable and creative experience to be truly fulfilling. Laravel takes the pain out of development by easing common tasks used in many web projects, such as:

- [Simple, fast routing engine](https://laravel.com/docs/routing).
- [Powerful dependency injection container](https://laravel.com/docs/container).
- Multiple back-ends for [session](https://laravel.com/docs/session) and [cache](https://laravel.com/docs/cache) storage.
- Expressive, intuitive [database ORM](https://laravel.com/docs/eloquent).
- Database agnostic [schema migrations](https://laravel.com/docs/migrations).
- [Robust background job processing](https://laravel.com/docs/queues).
- [Real-time event broadcasting](https://laravel.com/docs/broadcasting).

Laravel is accessible, powerful, and provides tools required for large, robust applications.

## Learning Laravel

Laravel has the most extensive and thorough [documentation](https://laravel.com/docs) and video tutorial library of all modern web application frameworks, making it a breeze to get started with the framework.

In addition, [Laracasts](https://laracasts.com) contains thousands of video tutorials on a range of topics including Laravel, modern PHP, unit testing, and JavaScript. Boost your skills by digging into our comprehensive video library.

You can also watch bite-sized lessons with real-world projects on [Laravel Learn](https://laravel.com/learn), where you will be guided through building a Laravel application from scratch while learning PHP fundamentals.

## Agentic Development

Laravel's predictable structure and conventions make it ideal for AI coding agents like Claude Code, Cursor, and GitHub Copilot. Install [Laravel Boost](https://laravel.com/docs/ai) to supercharge your AI workflow:

```bash
composer require laravel/boost --dev

php artisan boost:install
```

Boost provides your agent 15+ tools and skills that help agents build Laravel applications while following best practices.

## Contributing

Thank you for considering contributing to the Laravel framework! The contribution guide can be found in the [Laravel documentation](https://laravel.com/docs/contributions).

## Code of Conduct

In order to ensure that the Laravel community is welcoming to all, please review and abide by the [Code of Conduct](https://laravel.com/docs/contributions#code-of-conduct).

## Security Vulnerabilities

If you discover a security vulnerability within Laravel, please send an e-mail to Taylor Otwell via [taylor@laravel.com](mailto:taylor@laravel.com). All security vulnerabilities will be promptly addressed.

## License

The Laravel framework is open-sourced software licensed under the [MIT license](https://opensource.org/licenses/MIT).
