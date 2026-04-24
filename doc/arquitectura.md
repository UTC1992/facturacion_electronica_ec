### Arquitectura

## Propósito

Añadir a WooCommerce la opción de emitir facturas cuando las ordenes realizadas pasan al estado completadas. 

## Composición del proyecto
  1. Plugin
    a) Módulos
      * Invoices
      * Business
  2. Api microservice
    a) servicios
      * creación de xml
      * firmado de xml
      * envío de xml a recepción 
      * envío de accessKey para autorización
