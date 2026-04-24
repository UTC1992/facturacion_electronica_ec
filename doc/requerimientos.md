### Requerimientos funcionales
1. Permitir ingresar datos del cliente para facturación en la pantalla de finalizar compra en WooCommerce añadir inputs para tipo de documento y identificación
2. Mostrar 3 nuevas columnas
  * Recibido (estado con icono y tooltip)
  * Autorizado (estado con icono y tooltip)
  * Envío de la factura al SRI (botón)
3. Pagina de configuración para datos del negocio
  * Nombre del Comercio
  * Razón Social
  * Ruc
  * Icono
  * firma
  * clave
  * ambiente
  * sucursal 
  * punto de emisión
  * secuencial (opcional si existe se usa y si no se usa el numeró de orden añadiendo los ceros que falten para llegar al 9 dígitos)
4. Guardar todos los datos necesarios en la tabla invoices para el envío al api de facturación
  * la info esta en `./api_contract.md` en el path `/invoice/sign`
  * esta información debe guardarse al crear el pedido (la información disponible) y debe tener un estado `Pendiente`
  * al recibir la response del api de facturación se debe guardar en la tabla lo que trae la response se puede ver en `./api_contract.md` en el path `/invoice/sign`

### Requerimientos técnicos
1. Conexión mediante api para envío de datos para la factura
2. Configuración de servicio para creación y envío de xml

## Requerimientos no funcionales
1. Control de errores
2. Estructura de response de errores en el api
  * Seguir el estándar RFC 7807
3. Si una factura falla en la recepción permitir reintentar
4. Si una factura falla en la autorización permitir reintentar
5. Si la orden o pedido cambia a completado el envío debe realizarse automáticamente
6. Los reintentos deben ser manuales
7. Se debe crear un objeto json al presionar el botón "Enviar SRI" o cuando el estado cambie a completado.
