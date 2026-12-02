# Doña Alicia · Gestión de chocolatería

Sistema web para administrar una chocolatería artesanal: clientes, productos y recetas, materias primas,
producción con lotes y vencimientos, ventas (cotizaciones, pedidos por encargo, crédito y abonos), compras y
órdenes de compra, gastos, metas, reportes y un dashboard de indicadores. Exporta a Excel y PDF.

Hecho con **Laravel 11**, **Jetstream**, **Inertia.js + Vue 3**, **Tailwind** y **MySQL**.

## Instalación

Requisitos: PHP 8.2+, Composer, Node.js 18+ y MySQL/MariaDB (por ejemplo, XAMPP).

```bash
git clone https://github.com/dani9873/Chocolateria.git
cd Chocolateria

composer install
npm install

cp .env.example .env          # en Windows: copy .env.example .env
php artisan key:generate
```

Crea una base de datos vacía (por ejemplo `chocolateria`) y ajusta `DB_DATABASE`, `DB_USERNAME` y `DB_PASSWORD`
en el archivo `.env`. Después:

```bash
php artisan migrate --seed         # tablas y estados de venta
php artisan storage:link           # IMPORTANTE: sin esto no cargan las imágenes de los productos
npm run build                      # (o `npm run dev` mientras desarrollas)
php artisan serve                  # http://127.0.0.1:8000
```

### Datos de demostración (opcional)

```bash
php artisan db:seed --class=DemoSeeder
```

Carga clientes, productos, ventas de dos años, compras, producción, gastos y metas para ver el sistema funcionando.
Solo corre si todavía no hay ventas.

## Configuración en `.env`

**Datos del negocio** (salen en las cotizaciones y comprobantes en PDF; los vacíos no se imprimen).
Los valores con espacios deben ir entre comillas:

```
EMPRESA_NOMBRE="Doña Alicia"
EMPRESA_TELEFONO="2234-5678"
EMPRESA_WHATSAPP="5555-1234"
EMPRESA_EMAIL="ventas@ejemplo.com"
EMPRESA_DIRECCION="4a calle 5-20, Zona 1, Antigua Guatemala"
EMPRESA_NIT="1234567-8"
```

**Correo electrónico.** Por defecto `MAIL_MAILER=log`: los correos (recuperar contraseña, verificación) **no se envían**,
solo se escriben en `storage/logs/laravel.log`. Para enviarlos de verdad configura un servidor SMTP, por ejemplo con
una cuenta de Gmail y una [contraseña de aplicación](https://myaccount.google.com/apppasswords):

```
MAIL_MAILER=smtp
MAIL_HOST=smtp.gmail.com
MAIL_PORT=587
MAIL_USERNAME=tu-cuenta@gmail.com
MAIL_PASSWORD="contraseña de aplicación"
MAIL_ENCRYPTION=tls
MAIL_FROM_ADDRESS=tu-cuenta@gmail.com
```

Mientras no tengas correo configurado, puedes cambiar la contraseña de un usuario desde la consola:

```bash
php artisan usuarios:restablecer-contrasena correo@ejemplo.com
```

## Pruebas automáticas

```bash
php artisan test
```

Las pruebas usan una base de datos MySQL **aparte** (`chocolateria_test`), que se crea sola con las credenciales del `.env`;
nunca tocan la base de datos real. Cubren ventas (descuentos, cupones, abonos, cotizaciones, reembolsos, stock),
inventario (producción, lotes, órdenes de compra, conteos), KPIs, reportes, límites de validación y los listados con
búsqueda y paginación en el servidor.
