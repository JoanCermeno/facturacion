# 🧾 Facturación — POS multi-empresa (SaaS)

## 🎯 Objetivos de la app

Aplicación tipo **POS (punto de venta)** multi-empresa para que el propietario de un negocio pueda:

- Registrar su **empresa**.
- Administrar **usuarios** con diferentes roles: administradores/dueños y cajeros.
- Registrar **productos y servicios**:
  - Clasificación por **departamentos**.
  - **Presentaciones** (ej: caja, bulto, paquete).
  - **Múltiples precios**: crédito, mayor, detal.
- Manejar **facturación y notas de entrega** (sin emitir facturas fiscales por ahora).
- **Facturar a crédito** y llevar las **cuentas por cobrar** de cada cliente (abonos, saldos).
- Llevar **control de stock e inventario**.
- Generar **reportes de ventas y ganancias**.
- Manejar **multi-moneda** (dólares, bolívares, pesos colombianos) con tasa de cambio.

Además, el sistema opera como **SaaS**: un super admin supervisa todas las empresas registradas y controla su acceso (mensualidad).

---

## 👥 Roles y acceso

### 🦸 Super Admin (Joan) — Panel Filament
- Entra por el panel **Filament** (`/admin`), no por la API del POS.
- Credenciales creadas por seeder local (la clave no se documenta aquí a propósito: solo vive en el seeder/entorno local).
- Puede **supervisar todo el sistema**: empresas registradas con sus usuarios, vendedores, productos, etc.
- Controla el **tiempo de expiración** de cada empresa (`companies.valid_until`) y su **estado** (`trial` / `active` / `suspended`).
- Puede **cortar el acceso a voluntad** si una empresa no paga la mensualidad.

### 🏢 Admin / Dueño de empresa
- Gestiona **su** empresa: crea usuarios (cajeros, vendedores), productos, precios, departamentos, métodos de pago.
- Puede facturar y ver reportes de su empresa.

### 💵 Cajero
- Opera el POS: vende, factura de contado y **a crédito**, registra **abonos** de clientes.

---

## ✅ Lo construido hasta ahora

### 1. Tablas principales
- **Users** → Usuarios con roles (dueño/admin, cajero, vendedor) + flag `is_superadmin`.
- **Companies** → Empresas + columnas SaaS: `status` (trial/active/suspended), `valid_until`, `settings`, `profit_formula`, logo, RIF.
- **Customers** → Clientes de cada empresa.
- **Sellers** → Vendedores asociados a una empresa.
- **Departments** → Clasificación de productos.
- **Currencies** → Monedas por empresa, con tasa de cambio y moneda base.
- **PaymentMethods** → Métodos de pago por empresa (efectivo, pago móvil, etc.), ligados a moneda.
- **Products / ProductUnits / PriceTypes / ProductPrices** → Catálogo con presentaciones y multi-precio.
- **PriceHistory** → Historial de cambios de precio.
- **InventoryOperation(+Detail)** → Cargo, descargo y ajustes de stock.
- **Invoices / Sales / SaleItems / SalePayments** → Facturación y ventas del POS (pagos con vuelto incluido).
- **CashRegisters(+Details)** → Caja registradora: apertura, cierre, historial.

### 2. Controladores
Auth · Profile · User · Company · Seller · Cashier · Department · Currency · Product · ProductUnit · ProductImport · InventoryOperation · PaymentMethod · Customer · Pos · Sale · CashRegister · Dashboard · Pricing

### 3. Panel Filament (`/admin`) — solo super admin ✅
- Acceso restringido a `is_superadmin` (`canAccessPanel`); el flag solo se asigna por seeder, nunca por API.
- **CompanyResource**: editar `status` (trial/active/suspended) y `valid_until` (fecha de corte de mensualidad); supervisión de usuarios, vendedores y **productos** por empresa.
- **UserResource** para gestión de usuarios.
- **Middleware SaaS** (`company.active`) en todas las rutas protegidas: empresa `suspended` o con `valid_until` vencida → **402** `{ message, company_status, valid_until }`. La fecha de corte incluye el día (vence al día siguiente). El login no se bloquea: el token se emite normal y el front muestra la pantalla de suspendido.
- Seeder: `SuperAdminSeeder` crea a Joan (`joan@admin.com`), idempotente, corre dentro de `db:seed`.

### 4. Rutas actuales (`api.php`)

#### 🔐 Autenticación
- `POST /auth/register` · `POST /auth/login` · `POST /auth/logout` (Sanctum)

#### 👤 Perfil y usuarios
- `GET /user` · `GET|PUT /profile` · `PUT /profile/password`
- `apiResource('users')`

#### 🏢 Empresa
- `GET|PUT /companies/{id}` · `GET|PUT /my-company` · `POST /companies/logo`

#### 🧑‍💼 Equipo
- `GET|POST /sellers` · `PUT|DELETE /sellers/{id}`
- `GET|POST /cashiers`

#### 📦 Catálogo
- `apiResource('departments')` · `apiResource('products')` · `apiResource('product-units')`
- `POST /products/import` (importación masiva)
- `GET /pricing` · `PUT /pricing/update` · `GET /pricing/history`

#### 💱 Monedas y pagos
- `apiResource('currencies')` · `GET /currencies/conversions` · `PATCH /currencies/{id}/rate` · `PATCH /currencies/{id}/set-base`
- `apiResource('payment-methods')`

#### 👥 Clientes
- `apiResource('customers')`

#### 🧮 Inventario
- `apiResource('inventory-operations')` (filtros por `operation_type`, `from`, `to`)

#### 🛒 POS y ventas
- `GET /pos/search` · `GET /pos/price-types`
- `apiResource('sales')->only(index, store, show)`
- `GET /cash-registers/current` · `POST /cash-registers` · `POST /cash-registers/{id}/close` · `GET /cash-registers`
- `GET /dashboard/stats`

> 📬 Para más detalle de cada petición, ver la colección [bruno](docs/bruno).

---

## 🗺️ Próximos módulos (estructura para comenzar)

### Fase 1 — Panel Super Admin + control SaaS 🔐

**Objetivo:** Joan supervisa y controla el acceso de las empresas desde Filament.

1. **Seeder super admin**: usuario de Joan con `is_superadmin = true`.
2. **Acceso al panel**: restringir Filament (`canAccessPanel`) solo a super admins.
3. **Control de suscripción** en `CompanyResource`:
   - Editar `status` (trial / active / suspended) y `valid_until` (vencimiento de la mensualidad).
   - Vistas de supervisión: empresa → usuarios, vendedores (ya existen) + **productos** (agregar RelationManager).
4. **Middleware SaaS en la API**: si la empresa del usuario autenticado está `suspended` o con `valid_until` vencida → se rechaza el acceso (HTTP 402/403 con mensaje de mensualidad pendiente). El super admin no pasa por la API, así que nunca se bloquea a sí mismo.

### Fase 2 — Facturación a crédito y cobranzas 💰

**Objetivo:** vender a crédito y llevar las cuentas por cobrar de cada cliente.

#### Reglas de negocio
- Una venta puede ser de **contado** o **a crédito**. Si es a crédito, el **cliente es obligatorio**.
- Cada factura a crédito nace con **saldo = total** y estado: `pendiente` → `parcial` → `pagada`.
- **Abonos**: el cajero registra pagos parciales con dos modalidades:
  - **A factura específica** → se descuenta solo de esa factura.
  - **A cuenta global** → el sistema distribuye el abono entre las facturas pendientes del cliente (de la más vieja a la más nueva, FIFO).
    - Ej: 3 facturas de 100 c/u, el cliente abona 200 → quedan 2 pagadas y 1 pendiente.
- **Historial de abonos** consultable por cliente y por factura.
- **Pago móvil** 🇻🇪: al cobrar con un método de pago tipo pago móvil, se guarda la **referencia: últimos 4 dígitos** de los 10 que emite el banco. Aplica tanto para abonos como para ventas de contado.

#### Modelo de datos propuesto
| Cambio | Detalle |
|---|---|
| `sales` | + `payment_type` (contado/credito) · + `due_date` nullable · saldo y estado de pago |
| `sale_payments` | + `reference` (4 dígitos, nullable) para pago móvil en ventas de contado |
| **`credit_payments`** (nueva) | Abono: `company_id`, `customer_id`, `user_id` (quién cobró), `payment_method_id`, `currency_id`, `amount`, `amount_in_base`, `reference` nullable |
| **`credit_payment_applications`** (nueva) | Pivote `credit_payment_id` ↔ `sale_id` + `amount` aplicado (soporta abono global distribuido y abono dirigido) |

#### Endpoints propuestos
- `POST /sales` con `payment_type=credito` → facturar a crédito.
- `GET /customers/{id}/account` → **estado de cuenta**: facturas pendientes con detalle, saldo por factura y saldo global.
- `POST /credit-payments` → registrar abono (a factura o a cuenta global), con método de pago y referencia si es pago móvil.
- `GET /credit-payments?customer_id=…` → historial de abonos.

#### Tests a escribir
- Venta a crédito crea saldo pendiente.
- Abono a factura específica reduce solo esa factura.
- Abono global distribuye FIFO entre facturas.
- Referencia de pago móvil se guarda (4 dígitos).
- Middleware SaaS bloquea empresas suspendidas/vencidas.

---

## ⚠️ Notas
- Bug detectado (pendiente de fix): en `routes/api.php` hay un typo en la ruta `PUT /pricing/update` (`pricingPricingController`).
