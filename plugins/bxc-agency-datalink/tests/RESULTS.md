# Resultado de pruebas — bxc-agency-datalink 1.0.0

- Fecha: 2026-11-29
- Entorno: WordPress 6.8.3 · PHP 8.3.6 · MariaDB 10.11.14
- Instalación: WordPress con la suite (instalación limpia desde ZIP); y por separado actualización sobre un sitio cliente con datos (mismos resultados: 102 correctas, 0 fallidas / 102 correctas, 0 fallidas)
- Ejecutado dos veces seguidas sobre la misma base (idempotencia).
- Comando: `wp eval-file wp-content/plugins/bxc-agency-datalink/tests/integration.php`
- **Resultado: 102 correctas, 0 fallidas** (2.ª ejecución: 102 correctas, 0 fallidas)
- Contact Form 7 simulado (clases y objetos de prueba): la descarga de CF7 está bloqueada en el entorno.

```
1. Instalación
  ✓ Nueve tablas propias creadas
  ✓ Identificador de instalación UUID v4
  ✓ Mantenimiento diario programado
  ✓ Versión de esquema registrada

2. Credenciales (KEYPASS)
  ✓ Formato bxcdl_<kid>_<secreto 256 bits>
  ✓ El secreto se guarda cifrado (no aparece en la base de datos)
  ✓ Cifrado AES-256-GCM reversible y autenticado
  ✓ Dos claves generadas nunca coinciden
  ✓ Rotación: la nueva queda activa y la anterior en período de gracia
  ✓ La clave en gracia sigue siendo válida
  ✓ Vencida la gracia, la clave anterior deja de valer
  ✓ Sin período de gracia, la rotación revoca la anterior al instante
  ✓ KEYPASS malformada no se interpreta
  ✓ La generación de credenciales queda en la actividad del sitio

3. Autenticación de la API
  ✓ Petición firmada correcta → 200
  ✓ Respuesta firmada con la misma clave (integridad verificable)
  ✓ Respuesta sin caché
  ✓ La respuesta no contiene secretos ni la KEYPASS
  ✓ Reutilizar el nonce (replay) → 401
  ✓ Firma incorrecta → 401
  ✓ Firmada con otra clave → 401
  ✓ Marca de tiempo fuera de ventana (±5 min) → 401
  ✓ Identificador de sitio ajeno → 401
  ✓ Cabeceras incompletas → 401
  ✓ Parámetros alterados tras firmar → 401
  ✓ Clave revocada por rotación → 401
  ✓ Mensaje de error genérico (no revela el motivo)
  ✓ Sin autenticación no hay acceso a los datos → 401
  ✓ HTTP sin cifrar rechazado → 403
  ✓ Con HTTPS se acepta
  ✓ Lista de IP: se descartan valores no válidos
  ✓ IP fuera de la lista permitida → 403
  ✓ IP permitida → 200
  ✓ Límite de solicitudes por minuto → 429
  ✓ Bloqueo temporal tras 10 fallos (aun con firma válida) → 429
  ✓ El bloqueo afecta solo a la IP de origen
  ✓ Registro de conexiones (IP, endpoint, kid, resultado)
  ✓ El registro nunca guarda firmas ni secretos
  ✓ Revocar todas: acceso denegado de inmediato → 401

4. Recolección de tráfico (sin cookies)
  ✓ Bot por agente de usuario descartado
  ✓ Navegador automatizado (webdriver) descartado
  ✓ Agente vacío descartado
  ✓ URL de otro dominio rechazada
  ✓ Identificador de sesión corto rechazado
  ✓ Página vista registrada
  ✓ Recarga inmediata no duplica
  ✓ 4 vistas, 3 sesiones, 2 visitantes (huella diaria)
  ✓ Solo se guarda la ruta (sin parámetros ni datos personales)
  ✓ Referente por sesión (host, sin www ni búsqueda)
  ✓ UTM por sesión, normalizada en minúsculas
  ✓ Las huellas no contienen IP ni agente en claro
  ✓ Endpoint público responde 204 sin revelar el resultado
  ✓ Carga útil > 4 KB ignorada
  ✓ Con el tráfico desactivado no se registra
  ✓ Límite de recolección por IP (120/min)
  ✓ Script respeta Do Not Track / GPC y no usa cookies

5. Formularios (Contact Form 7, simulado)
  ✓ Campos sensibles descartados al guardar la configuración
  ✓ Campo sensible guardado por otra vía tampoco se usa
  ✓ 12 registros guardados
  ✓ Información adicional solo en los 10 más recientes
  ✓ Información adicional cifrada en la base de datos
  ✓ Solo los campos autorizados (sin contraseña ni mensaje)
  ✓ Página sin parámetros; referente como host; UTM normalizada
  ✓ Envío fallido registrado con su estado
  ✓ Captura vía gancho de CF7 con atribución del campo oculto
  ✓ Campo oculto _bxc_dl agregado al formulario
  ✓ Un error interno nunca interrumpe a CF7
  ✓ Con formularios desactivado no se captura

6. Actividad administrativa
  ✓ Inicio de sesión
  ✓ Inicio de sesión fallido (advertencia)
  ✓ Contenido publicado
  ✓ Contenido modificado
  ✓ Contenido a la papelera
  ✓ Contenido eliminado
  ✓ Cambio de configuración con valores anterior y nuevo
  ✓ Opción privada: se registra el cambio sin el valor
  ✓ Opciones fuera de la lista no se registran
  ✓ Plugin activado (advertencia)
  ✓ Usuario creado
  ✓ Cambio de rol con origen y destino
  ✓ Usuario eliminado
  ✓ Actualización de WordPress y de plugins (uno por plugin)

7. API de datos
  ✓ Formularios por cursor (lote de 5, has_more)
  ✓ Registros antiguos sin información adicional en la API
  ✓ Los 10 más recientes viajan con información adicional
  ✓ Siguiente lote continúa tras el cursor
  ✓ Actividad por cursor con etiquetas legibles
  ✓ Tráfico diario con páginas, referentes y campañas
  ✓ Rango de fechas no válido → 400
  ✓ Rango superior al máximo → 400
  ✓ Informe agregado (30 días por defecto)

8. Retención y mantenimiento
  ✓ Elimina formularios fuera de retención
  ✓ Elimina actividad fuera de retención
  ✓ Elimina tráfico fuera de retención
  ✓ Purga nonces vencidos
  ✓ Retención acotada a mínimos seguros

9. Panel de administración
  ✓ Muestra el identificador y la URL de la API
  ✓ Nunca muestra secretos guardados
  ✓ KEYPASS nueva visible una sola vez
  ✓ Formularios protegidos con nonce
  ✓ Sin manage_options no se muestra nada

10. Desinstalación
  ✓ uninstall.php elimina tablas, opciones, transitorios y cron

Resultado: 102 correctas, 0 fallidas
```
