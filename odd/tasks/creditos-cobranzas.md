# Feature: Créditos y Cobranzas (Fase 2)

Backend del módulo de cuentas por cobrar del POS SaaS (facturacion). Contrato cerrado con el frontend pos-system-app el mismo día del pedido. Joan (super admin) NO opera este módulo: lo usan admins y cajeros de cada empresa.

## Specs

- S1: "necesito una forma de llevar las cuentas, un modulo para facturas a creditos. Es decir que yo como cajero, pueda facturar a credito. y que de alguna forma despues pueda ver las facturas que debe cada cliente con sus detalles"
- S2: "el modulo de cobranzas debe ser capaz de restar tanto a cada factura, registra abonos. o tambien una sola cuenta en global ir reduciendo si 3 facturas dan 100 cada una. y aboan 200 poder restar a toda la cuenta, o tambien restar a cualquier factura que el elija. y despues ver los abonos que ha echo"
- S3: "aca en venezuela una forma de pago muy comun es el pago movil, ya contamos con una lista y la base de datos tiene los tipos de pagos. si es pago movil neceisto poder almacernar el codigo de referencia del pagomovil genralmente los banco emiten 10 numeros pero uno como comercio solo anota los ultimos 4, bueno necesito llevar esos registros de pago movil en caso de que hagan pago movil tambien"
- S4 (contrato front): POST /sales payment_type "contado"|"credito"; credito exige client_id + due_date; status calculado (pendiente/parcial/pagada/vencida), nunca almacenado.
- S5 (contrato front): GET /sales?payment_type=credito&status=&due_before=&upcoming=&from=&to= → items { id, invoice_number, customer_id, customer_name, total, paid_amount, balance, status, due_date, created_at }, paginado.
- S6 (contrato front): POST /credit-payments { customer_id, amount, currency_id, payment_method_id, reference?, allocations?: [{sale_id, amount}] }; sin allocations → FIFO global; respuesta 201 con allocations aplicadas [{ sale_id, invoice_number, amount_applied, balance_after, status_after }]. GET /credit-payments?customer_id= → historial.
- S7 (contrato front): GET /customers/{id}/account → { data: { customer, invoices: [{ sale_id, invoice_number, date, due_date, total, paid_amount, balance, status, currency_id, code }], balances_by_currency: [{currency_id, code, balance}], balance_total_base } }. Saldos NO mezclan monedas; abono registra exchange_rate y amount_in_base; allocations en moneda de la factura.
- S8 (contrato front): payment_methods.requires_reference (bool); reference valida /^\d{4}$/ cuando el método lo requiere, tanto en abonos como en sale_payments de contado. Envelope { data }, 422 { message, errors }, ISO 8601, montos números 2 decimales.

## Tasks

- T1 (S4,S7,S8): Migraciones + modelos: sales(+payment_type,+due_date), sale_payments(+reference), payment_methods(+requires_reference), credit_payments, credit_payment_applications. Modelos CreditPayment/CreditPaymentApplication, relaciones en Sale/Customer/PaymentMethod.
- T2 (S1,S3,S4,S8): POST /sales acepta crédito (validaciones client_id+due_date, sin pagos) y valida reference en pagos de contado con métodos requires_reference.
- T3 (S4,S5): GET /sales filtros cobranzas + campos calculados (paid_amount, balance, status) en el resource.
- T4 (S2,S6,S7): CreditPaymentController store (allocations dirigidas | FIFO global, conversión de moneda con tasa registrada) + index historial.
- T5 (S1,S7): GET /customers/{id}/account.
- T6 (S8): requires_reference en respuestas de payment-methods.
- T7: Cierre: suite, README, memoria, aviso a front.

## Log

- L1 (Joan): "mira actualizame el readme, va a existir un super admin que va a entrar desde filament... necesito una forma de llevar las cuentas, un modulo para facturas a creditos..." (pedido completo con créditos, abonos, pago móvil).
- L2 (Joan): "quiero que te conectes con el agente frontend... ambos deben trabjaar juntos y hablar el mismo idioma".
- L3 (front pos-system-app): compatibilidad confirmada + ajustes a–e, moneda, SaaS 402, formato general (ver memoria id 12 y S4–S8).
- L4 (Joan): "si hazlo! y me informas" → luz verde a Fase 2.
