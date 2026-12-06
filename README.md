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
npm ci
npm run build
composer run dev
```

Configura `APP_NAME` en tu entorno para mostrar el nombre de la tienda.
Para desarrollo de estilos tambien puedes usar `npm run dev`.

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
  manualmente en Lunar. No se envían instrucciones por correo automáticamente.
- La opción de tarjeta se muestra deshabilitada. Redsys aún no está integrado:
  hará falta contratar y configurar el TPV, implementar la redirección y verificar
  las notificaciones firmadas antes de aceptar pagos.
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
opcionales, en PNG o JPG de hasta 5 MB; para diseños de mangas o archivos mayores
debe contactar con la tienda. Las observaciones quedan asociadas a la línea del
pedido. Todas las unidades de una línea llevan la misma personalización.
Para prendas con tallas, nombres o dorsales distintos, el cliente puede crear
una lista y añadirlas juntas. Las opciones, imágenes y observaciones de la
lista son comunes; cada prenda conserva su propia talla, nombre y dorsal.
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
servidor web permiten imágenes de 5 MB y el tamaño adicional de la petición.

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
