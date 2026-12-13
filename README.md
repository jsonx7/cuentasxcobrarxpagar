# Cuentas por Cobrar y Pagar

Sistema de administración de **cuentas por cobrar** (clientes externos) y **cuentas por pagar** (proveedores), construido con **Laravel 13**, **PHP 8.3**, **MySQL/MariaDB**, **Tailwind CSS 4**, **Alpine.js 3**, **Vite 7** y **DomPDF**.

UI, validaciones y mensajes en español. El plan de amortización mensual y la mora replican `interesmoratorio.xlsx`. El sistema inicia vacío (sin datos de ejemplo) y no incluye el reporte "Cartera por fecha" del proyecto de préstamos. Los planes de pago existentes se pueden importar desde Excel al crear una cuenta por cobrar.

---

## Funcionalidades

- **Clientes**: dos tipos, persona natural y persona jurídica. La natural exige nombre completo y DUI (`00000000-0`); la jurídica exige nombre o razón social, NIT, NRC y representante legal. Ambas comparten teléfono, correo, dirección, notas y estado. Se pueden inactivar; no se eliminan si tienen contratos.
- **Cuentas por cobrar (contratos)**:
  - Código `CR-{año}-{0001}` automático; también puedes escribir uno propio (se normaliza a mayúsculas y no puede repetirse).
  - Frecuencias al crear: pago único y mensual. Los vencimientos se anclan al día del primer pago sin desbordamiento de mes.
  - El detalle incluye un **historial de pagos** con saldo posterior por abono.
  - Plan de amortización generado con la lógica mensual de `interesmoratorio.xlsx`, con vista previa en vivo.
  - Tasa de mora mensual configurable por contrato (por defecto 5 %).
  - Contratos inmutables: se crean, se cancelan o se eliminan (sin editar). Se pueden descargar el plan de pagos y el **estado de cuenta** (deuda + historial de pagos) en PDF.
  - **Exoneración de mora**: cuando el contrato ya está **pagado en su totalidad** y aún tiene mora pendiente, un usuario operativo puede exonerarla indicando un motivo. La mora exonerada se guarda aparte (`installments.mora_exonerada`), no se registra como pago, deja de cobrarse y el contrato queda cerrado en estado **Pagado**.
  - **Importación de planes desde Excel** (`/cuentas-por-cobrar/importar`): sube el archivo del cliente, elige si es persona natural o jurídica y revisa una vista previa antes de confirmar. Se crea el cliente (o se reutiliza por DUI/NIT) y el contrato con las cuotas **tal como vienen en el Excel**, sin recalcular PMT. El capital se valida con los valores exactos de las fórmulas, de modo que las diferencias de centavos por redondeo no bloquean la importación. Las filas marcadas `PAGADO` se registran como abonos históricos. La fecha de desembolso se toma del Excel o, si falta, se calcula un mes antes de la primera cuota; la vista previa permite ajustarla y valida que no sea posterior a la primera fecha de pago. Solo se lee la primera hoja; la plantilla descargable se genera al vuelo.
- **Abonos**:
  - Solo en dinero. Se registra el monto, la fecha, el método, la referencia y las notas.
  - Se aplican primero a las cuotas más antiguas (FIFO) o a una cuota específica, mediante `payment_allocations`.
  - Pago de mora separado del capital, con su propia asignación (`tipo='mora'`).
  - Se pueden eliminar y los saldos, estados y mora pagada se restituyen automáticamente.
  - Validación para no pagar más que el saldo de la cuota/contrato ni más mora de la pendiente.
- **Proveedores y cuentas por pagar**:
  - Código `CP-{año}-{0001}` automático; también puedes escribir uno propio (se normaliza a mayúsculas y no puede repetirse).
  - Obligaciones con concepto, **total de la deuda**, emisión y **primera fecha de pago**; pagos directos (sin PMT ni número de cuotas).
  - Seguimiento **mensual**: la primera fecha indicada es el primer recordatorio y cada abono normal mueve la próxima fecha un mes (anclada al mismo día, equivalente a EDATE). La deuda saldada deja de mostrar recordatorio. Son solo recordatorios: **no generan intereses ni mora**. El detalle y el panel muestran la próxima fecha y avisan cuántos recordatorios están vencidos.
  - Cada pago lleva su **concepto** obligatorio, fecha, monto, método, referencia y notas.
  - Cada pago puede llevar adjunta la **factura en PDF** (opcional, máximo 10 MB). Se puede cargar al registrar el pago o después desde el historial de la obligación; admite reemplazo y eliminación. Los archivos se guardan en el disco privado `storage/app/private/facturas` y se consultan mediante una ruta autenticada, nunca por URL pública.
  - Si al crear la obligación se abonó **prima o anticipo**, marca la opción e indica monto y fecha: se registra como un pago con concepto «Prima», descuenta el saldo y aparece en el historial (se puede eliminar como cualquier otro pago). La prima es un anticipo: **no mueve** la próxima fecha de pago.
  - Estados: pendiente, parcial, pagado y cancelado.
  - El detalle permite descargar el **estado de cuenta** en PDF: total de la deuda, pagado, saldo, próxima fecha e historial de pagos con concepto.
  - Reporte de **próximos pagos** (`/cuentas-por-pagar/proximos`): recordatorios con fecha desde hoy, ordenados por fecha, con filtros por texto/proveedor/rango de fechas y exportación a PDF. Complementa la vista de pagos vencidos.
- **Reportes**: dos consolidados independientes, uno de **cuentas por cobrar** y otro de **cuentas por pagar**, cada uno con sus propios filtros, columnas y totales, exportables a PDF. Incluye además el reporte de **cuotas con mora pendiente** (vencidas o ya pagadas) con días de atraso y su PDF. La portada de Reportes resume los KPIs y agrupa los accesos por cobrar/pagar.
- **Panel**: KPIs de cobros y pagos, próximos vencimientos, obligaciones por vencer y recordatorios vencidos.
- **Usuarios y roles**:
  - `admin`: acceso total, incluida la administración de usuarios.
  - `operador`: puede gestionar clientes, proveedores, contratos, abonos y obligaciones; no puede administrar usuarios.
  - `consulta`: solo lectura (incluye reportes y PDF).
- **Auditoría básica**: usuario que registra cada abono u obligación.

---

## Cálculo de la amortización (igual que `interesmoratorio.xlsx`)

- Tasa periódica mensual: `tasa_anual / 100 / 12`.
- Plazo: número de meses; cada mes genera una cuota.
- Cuota fija: `PMT(tasa_mensual, plazo, -monto)`.
- Interés de cada cuota: `saldo_pendiente × tasa_mensual`.
- Abono a capital: `cuota - interés`; saldo final: `saldo_anterior - abono_capital`.
- Vencimientos mensuales anclados al día del primer pago (`31/01 → 28/02 → 31/03`).
- La última cuota ajusta el saldo restante para cerrar el contrato.

Ejemplo de referencia (`monto = 1500`, `tasa = 8 %`, `plazo = 30 meses`):

| Concepto        | Valor     |
| --------------- | --------- |
| Cuota           | `55.33`   |
| Interés cuota 1 | `10.00`   |
| Saldo cuota 1   | `1454.67` |

---

## Cálculo de mora (igual que `interesmoratorio.xlsx`)

```
mora = base × (tasa_mora_mensual / 100) / 30 × días_de_atraso
```

- Mientras la cuota tiene saldo, `base = capital × (saldo / monto)`, donde `saldo = monto - monto_pagado`.
- Al saldar una cuota se guarda esa base en `installments.mora_base`. La mora sigue contando días hasta la fecha de pago de la mora, aunque el préstamo ya esté pagado.
- Al pagar la mora por completo se guarda `installments.mora_fecha_hasta` y el conteo se detiene.
- Los pagos parciales de mora no cambian la base; el resto sigue generando mora.
- Solo se calcula cuando `fecha_vencimiento < fecha de cálculo` (días corridos, sin capitalización).
- Tasa por defecto 5 % mensual; se puede sobreescribir en cada contrato.
- La mora **nunca** se suma al capital del contrato: se controla en `installments.mora_pagada` y en abonos con `tipo='mora'`. Se puede pagar de forma opcional incluso después de cancelar el préstamo.
- La mora **exonerada** se guarda en `installments.mora_exonerada` (no es un pago y no infla ingresos). Solo se permite cuando el contrato está pagado en su totalidad; fija `mora_fecha_hasta` para detener el conteo y deja el contrato en estado **Pagado**. La mora pendiente se calcula como `calculada - pagada - exonerada`.

Referencias de la hoja:

| Capital   | Tasa  | Días | Mora     |
| --------- | ----- | ---- | -------- |
| `1111.92` | 5 %   | 98   | `181.61` |
| `833.05`  | 5 %   | 1    | `1.39`   |

> El saldo del contrato es `total_a_pagar - total_pagado` (capital + intereses futuros) y no incluye la mora pendiente.

---

## Requisitos

- PHP **8.3+** con extensiones `pdo_mysql`, `mbstring`, `gd`, `intl`, `zip`.
- Composer 2.
- Node.js 20+ y npm.
- MySQL 8 o MariaDB 10.6+.

Dependencias principales: `barryvdh/laravel-dompdf` (PDF) y `phpoffice/phpspreadsheet` (lectura de planes de pago en Excel y generación de la plantilla descargable).

---

## Instalación local (WAMP)

1. Coloca el proyecto en `C:\wamp64\www\cuentascyp`.
2. Crea la base de datos:

   ```sql
   CREATE DATABASE cuentascyp CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
   ```

3. Copia y ajusta el entorno:

   ```bash
   cp .env.example .env
   php artisan key:generate
   ```

   Para WAMP el `.env` debe incluir:

   ```env
   APP_URL=http://localhost/cuentascyp/public
   ASSET_URL=http://localhost/cuentascyp/public
   DB_DATABASE=cuentascyp
   ```

4. Instala dependencias y prepara la base de datos:

   ```bash
   composer install
   npm install
   php artisan migrate --seed --force
   npm run build
   ```

5. Abre `http://localhost/cuentascyp/public`.

> Con `php artisan serve`, ajusta `APP_URL` y `ASSET_URL` a `http://127.0.0.1:8000`. WAMP no ejecuta Vite en modo dev: tras cambiar JS/CSS corre `npm run build`.

### Usuarios iniciales

| Rol      | Correo                     | Contraseña    |
| -------- | -------------------------- | ------------- |
| Admin    | `admin@cuentascyp.test`    | `Admin123!`   |
| Consulta | `consulta@cuentascyp.test` | `Consulta123!` |

Se pueden cambiar con `SEED_ADMIN_*` y `SEED_CONSULTA_*` antes de sembrar. **Cambia las contraseñas en producción.** El rol `operador` se crea desde **Usuarios** (solo admin).

---

## Pruebas

```bash
php artisan test
php artisan test --filter=RolePermissionsTest
vendor/bin/pint
```

Los tests usan SQLite en memoria (`phpunit.xml`) y `RefreshDatabase`. Cubren la amortización de referencia, la mora del Excel, CRUD de clientes/proveedores, creación de contratos y su plan, abonos en dinero y mora con su reversión, validaciones, obligaciones por pagar, facturas PDF de los pagos (carga, reemplazo, descarga y borrado), importación de planes desde Excel (parser, cliente natural/jurídica, capital mayor al monto, duplicados, permisos y plantilla), PDF y permisos por rol.

---

## Despliegue en Coolify

El `Dockerfile` multi-stage compila los assets con Node 22 y ejecuta la aplicación con `serversideup/php:8.3-fpm-nginx` en el puerto **8080**.

La imagen también prepara el sistema de archivos: crea `storage/framework/cache/data`, `storage/framework/sessions`, `storage/framework/views`, `storage/logs`, `storage/app/private/facturas` y `bootstrap/cache`, y les aplica propietario `www-data:www-data` con permisos `775`. Con eso Laravel puede escribir sin ajustes manuales y el volumen de facturas hereda los permisos correctos al crearse.

1. Crea un servicio **MySQL** con volumen persistente y una **Application** desde el repositorio (Build Pack `Dockerfile`, puerto `8080`).
2. Copia `.env.production.example` en las variables de entorno de la Application:
   - Genera `APP_KEY` con `php artisan key:generate --show`.
   - Ajusta `APP_URL` al dominio/IP público.
   - Copia las credenciales internas del servicio MySQL (`DB_HOST`, `DB_DATABASE=cuentascyp`, `DB_USERNAME`, `DB_PASSWORD`). Si falta `DB_CONNECTION`, Laravel usa SQLite efímero y la app falla tras el deploy.
   - `SESSION_SECURE_COOKIE=true` con HTTPS; `false` si publicas por IP en HTTP.
3. Despliega y ejecuta una vez en la terminal del contenedor:

   ```bash
   php artisan migrate --force
   php artisan db:seed --force
   php artisan config:cache
   php artisan route:cache
   php artisan view:cache
   ```

El seeder es idempotente. `AUTORUN_ENABLED=false` evita migraciones automáticas en cada arranque; los logs van a la salida estándar (`LOG_CHANNEL=stderr`) y los assets se compilan dentro de la imagen.

### Volumen persistente para las facturas PDF

Las facturas de los pagos de cuentas por pagar se guardan en el disco privado `storage/app/private/facturas` (nunca en `public/`). En Docker el sistema de archivos del contenedor es efímero: **sin un volumen persistente, los PDFs se pierden en cada redeploy**.

En Coolify:

1. Abre la Application → **Storages** (o *Persistent Storage*).
2. Agrega un volumen con destino:

   ```text
   /var/www/html/storage/app/private/facturas
   ```

3. Permisos: la imagen ya crea `storage/app/private/facturas` como `www-data:www-data` con permisos `775`, así que un **volumen nombrado nuevo** hereda ese propietario al crearse y no necesita nada más. Si usas un **bind mount**, o si el volumen ya existía con propietario `root` (creado antes de este cambio), corrígelo una sola vez:

   ```bash
   chown -R 33:33 storage/app/private/facturas
   chmod -R 775 storage/app/private/facturas
   ```

   Para confirmar, revisa `id` y `ls -ld storage/app/private/facturas` dentro del contenedor: el dueño debe ser `www-data` (UID/GID `33`).

4. Incluye ese volumen en los respaldos del servidor.

Equivalente en `compose.yml`:

```yaml
services:
  app:
    volumes:
      - cuentascyp_facturas:/var/www/html/storage/app/private/facturas

volumes:
  cuentascyp_facturas:
```

Notas:

- No se requiere `php artisan storage:link`: los archivos se entregan mediante una ruta autenticada de Laravel.
- Si al adjuntar una factura aparece «No se pudo guardar la factura. Verifica el tamaño e intenta de nuevo.», revisa en este orden: que las migraciones estén al día (`php artisan migrate --force`, columnas `factura_*` en `payable_payments`), que `storage/app/private/facturas` exista y sea escribible por `www-data`, y que no haya una caché de configuración vieja (`php artisan optimize:clear`).
- Las facturas admiten hasta 10 MB. Asegúrate de que `upload_max_filesize` y `post_max_size` sean al menos `12M` tanto en el contenedor como en WAMP; de lo contrario PHP rechaza el archivo antes de que llegue a la aplicación.
- El almacenamiento local es válido con **una sola instancia**. Si algún día se escala horizontalmente, un archivo subido en una réplica no estará en las demás; en ese escenario hay que migrar a un almacenamiento compartido (S3 o compatible).
- Para comprobar el volumen: registra un pago con PDF, haz un redeploy y confirma que «Ver factura» sigue funcionando.

---

## Estructura relevante

```
app/
  Enums/                  Roles, frecuencias, estados y métodos de pago
  Http/Controllers/       Clientes, proveedores, cobros, abonos, pagos, reportes, usuarios
  Http/Requests/          Validaciones y normalización de DUI/montos
  Imports/
    ReceivablePlanParser  Lectura por etiquetas del Excel de planes de pago
  Models/                 Client, Supplier, Receivable, Installment, Payment, Payable, ...
  Services/
    AmortizationService   Plan mensual de interesmoratorio.xlsx
    MoraService           Mora de interesmoratorio.xlsx (5 % / 30, no capitalizada)
    ReceivableService     Contratos, abonos en dinero/mora y reversiones
    ReceivableImportService Importación de clientes y contratos desde Excel
    PayableService        Obligaciones y pagos directos
    PayableInvoiceStorage Facturas PDF locales de los pagos (disco privado)
    ReceivableCodeGenerator / PayableCodeGenerator
database/
  migrations/             Esquema de cobros, pagos y catálogos
  seeders/                Usuarios iniciales
resources/
  js/app.js               Alpine: vista previa del plan y modales de abono/pago
  views/                  Interfaces Blade y PDF
tests/                    Unitarias y de integración (SQLite en memoria)
Dockerfile                Imagen de producción para Coolify
```

---

## Licencia

Uso interno. Basado en el esqueleto de Laravel (MIT).
