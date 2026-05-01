Sprint 0 – Base: entorno, estructura del repo, reglas (`doc/rules.md`), roadmap y lectura de contratos (`doc/api_contract.md`, `doc/requerimientos.md`).
Sprint 1 – Negocio (`business`): migración tabla negocio, `BusinessRepository`/`BusinessService`, pantalla admin de datos fiscales (select ambiente SRI: pruebas `1`, producción `2`), guardado con nonce/permisos/validación.
Sprint 2 – Checkout + `invoices` + pedidos: inputs checkout tipo identificación (RUC `04`, cédula `05`) e identificación; tabla `invoices` con columnas del payload y response operativa; insert `Pendiente` al crear pedido; tabla intentos; columnas pedidos Recibido/Autorizado/botón Enviar SRI leyendo desde `invoices`; `InvoiceRepository`; envío inicial stub si hace falta.
Sprint 3 – Integración API: `InvoiceService`, cliente HTTP `POST /invoice/sign` y `POST /invoice/retry` (`retryMode` full vs `authorization_only`); persistir solo datos operativos de response (`accessKey`, `isReceived`, `isAuthorized`, `xmlFileSigned`); reintentos manuales; envío automático al pasar pedido a completado; sincronizar columnas desde `invoices`.
### Configuración en backend
Sprint 4 – Núcleo fiscal real: generación XML + firma + envío/recepción/autorización en ambiente de pruebas.
### Refactor y mejoras
Sprint 5 – UX + cierre: reintentos manuales, mejoras finales en columnas/acciones de órdenes, pruebas end-to-end y demo final.