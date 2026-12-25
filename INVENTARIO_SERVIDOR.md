# Inventario de vigilancia y correo del servidor

**Servidor:** Ubuntu 22.04  
**Aplicación:** `/var/www/sites/deportesvaed`  
**Última comprobación:** 25 de diciembre de 2026

Este fichero documenta la configuración que se comprobó durante la sesión. Es
un inventario local, no un mecanismo de vigilancia ni una prueba de que el
servidor esté libre de intrusiones. No contiene contraseñas, tokens, direcciones
de clientes ni el destinatario de las alertas.

## Auditoría del sistema

- `auditd` está instalado, activo y habilitado.
- La auditoría del kernel se activó (`enabled 1`); la última comprobación indicó
  `lost 0`.
- Las reglas están en `/etc/audit/rules.d/90-vigilancia.rules`, con permisos
  `600`, y se cargaron con `auditctl -R`.
- Se vigilan escrituras y cambios de atributos (`-p wa`) en:
  - Crontabs de usuarios, `/etc/crontab` y directorios cron habituales.
    Clave: `tareas_cron`.
  - `/etc/passwd`, `/etc/group` y `/etc/shadow`. Clave: `usuarios`.
  - `/etc/sudoers` y `/etc/sudoers.d/`. Clave: `permisos`.
  - `/etc/systemd/system/`. Clave: `servicios`.
- La última lista mostró 13 reglas activas. La unidad de `auditd` tiene un paso
  `augenrules --load` al arrancar, pero **no se ha validado la persistencia tras
  reiniciar el servidor**.

## Resumen de vigilancia por correo

- Programa: `/usr/local/sbin/resumen-seguridad`.
- Estado y destinatario: `/var/lib/resumen-seguridad/`.
- Se ejecuta cada cinco minutos mediante `/etc/cron.d/resumen-seguridad`, como
  `root`.
- Resume accesos SSH exitosos identificables, eventos de las claves auditadas
  y arranques de servicios systemd registrados en el journal.
- El resumen usa `msmtp` y una cuenta SMTP de Amazon SES Mail Manager. La
  configuración y la contraseña están en `/root/.msmtprc`, con permisos
  `600 root`; no deben copiarse a este repositorio ni compartirse.
- `msmtp` versión `1.8.16` está instalado. Se probó el envío y el usuario
  confirmó la recepción de un resumen automático.
- Para errores del programa: `journalctl -t resumen-seguridad`.

## Scheduler y confirmaciones de Laravel

- `cron` está activo y habilitado.
- `/etc/cron.d/deportesvaed-scheduler` ejecuta cada minuto
  `php8.4 artisan schedule:run` desde el directorio de la aplicación como
  `www-data`. La salida se envía al journal con la etiqueta
  `deportesvaed-scheduler`.
- `schedule:list` mostró `quotes:check-payments` y `confirmations:send`, ambos
  cada minuto.
- La migración
  `2026_12_24_111205_create_customer_confirmation_emails_table` figura como
  ejecutada.
- El checkout registra confirmaciones iniciales de transferencia autorizada y
  de sesiones de Stripe creadas. Los pagos se notifican al confirmarse según
  el método correspondiente. Los fallos se guardan para reintento.
- Durante la comprobación faltaba `app/Support/QuoteMailDelivery.php` en el
  servidor. Se subió; después se reintentó la confirmación pendiente. La tabla
  quedó con `Enviados: 1` y `Pendientes: 0`, y el usuario confirmó que recibió
  el correo.
- Para revisar las ejecuciones del scheduler:
  `journalctl -t deportesvaed-scheduler`.

## Comprobaciones de solo lectura

Ejecutar como `root`:

```sh
systemctl is-active auditd cron
systemctl is-enabled auditd cron
auditctl -s
auditctl -l
stat -c '%a %U' /root/.msmtprc
msmtp --version | head -n 1
cat /etc/cron.d/resumen-seguridad
cat /etc/cron.d/deportesvaed-scheduler
systemctl list-timers --all --no-pager
```

Para consultar solo cantidades de confirmaciones, sin mostrar datos de clientes:

```sh
cd /var/www/sites/deportesvaed
runuser -u www-data -- env \
  XDG_CONFIG_HOME=/var/www/sites/deportesvaed/storage/framework \
  XDG_DATA_HOME=/var/www/sites/deportesvaed/storage/framework \
  php8.4 artisan tinker --no-interaction --execute \
  'echo "Registros: ".DB::table("customer_confirmation_emails")->count().PHP_EOL; echo "Enviados: ".DB::table("customer_confirmation_emails")->whereNotNull("sent_at")->count().PHP_EOL; echo "Pendientes: ".DB::table("customer_confirmation_emails")->whereNull("sent_at")->whereNull("cancelled_at")->count().PHP_EOL;'
```

## Alcance y límites

- La vigilancia local **no audita todo el sistema**. Por ejemplo, estas reglas
  no cubren todos los servicios de usuario, tareas `at`, contenedores ni toda
  actividad de procesos.
- Un inicio de servicio puede ser legítimo y generar un aviso. El registro no
  siempre identifica quién solicitó el inicio.
- La monitorización depende de que cron, auditd, journal, red y SES funcionen.
  Los retrasos, rotación de registros o pérdida de eventos pueden afectar a los
  informes.
- Un atacante con privilegios de `root` podría modificar o desactivar las
  reglas, el programa, cron, sus registros o las credenciales locales. El correo
  de un servidor comprometido no es una copia externa e inalterable de la
  auditoría.
- No se ha probado un reinicio completo con estas reglas y tareas ya instaladas.
- Las revisiones anteriores de cron y temporizadores solo comprobaron las
  ubicaciones indicadas durante la sesión; no certifican que el host esté limpio.

Para una auditoría con mayor resistencia a manipulaciones, reenvía los registros
a un sistema separado y con acceso restringido.
