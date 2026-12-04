# Publicar el WMS en Render (HTTPS y enlace público)

Render construye la imagen con `docker/Dockerfile`, crea una base PostgreSQL 17 y publica la aplicación con HTTPS en `https://<servicio>.onrender.com`. Todo se define en `render.yaml`.

## Qué cambió para que funcione en Render
- `bootstrap/app.php`: la aplicación confía en el proxy de Render (`trustProxies`). Sin esto, detrás de HTTPS Laravel genera enlaces `http://`, el navegador los bloquea y la pantalla de acceso sale sin estilos o en bucle.
- `docker/render-entrypoint.sh`: al arrancar valida `APP_KEY`, migra la base, crea roles y administrador (repetible sin duplicar), inicia el programador de tareas dentro del contenedor y sirve en el puerto de Render.
- `render.yaml`: servicio web Docker + base `wms-db` conectada por `DB_URL`, cookies seguras, logs a la consola de Render y verificación de salud en `/up`.
- No se cargan datos de demostración: solo roles y el administrador.

## Pasos
1. **Código en GitHub:** haga commit y push de estos archivos al repositorio que Render va a leer (rama `main`).
2. **Genere la clave de la aplicación** (una sola vez) y cópiela completa, incluido `base64:`:
   ```
   docker compose run --rm -T tools php artisan key:generate --show
   ```
3. En Render: **New > Blueprint**, elija el repositorio y la rama `main`, y pulse **Apply**.
4. Render pide los valores secretos. Complete:
   - `APP_KEY`: la clave del paso 2.
   - `APP_URL`: `https://wms.onrender.com` (si el nombre está ocupado, Render agrega un sufijo; después de crear el servicio copie su dirección real y corrija este valor en **Environment**).
   - `WMS_ADMIN_USERNAME`, `WMS_ADMIN_EMAIL` y `WMS_ADMIN_PASSWORD` (12 o más caracteres): su cuenta de administrador.
5. Espere el primer despliegue (la construcción tarda varios minutos). Cuando el servicio diga **Live**, abra `https://<su-servicio>.onrender.com/admin` y entre con el administrador.
6. Recomendado: en **Environment** agregue `WMS_REQUIRE_2FA=true` para exigir verificación en dos pasos a los roles con más poder.

## Límites del plan gratuito (lo que debe saber)
- **El servicio se duerme** tras 15 minutos sin visitas y tarda cerca de 1 minuto en despertar. La primera pantalla después de un descanso carga lento.
- **La base gratuita EXPIRA a los 30 días** de crearse (con un plazo de gracia, luego se borra) y no incluye copias de seguridad. Sirve para demostración y pruebas, **no para guardar datos reales del negocio**.
- **La conciliación nocturna** (`wms:reconcile`, 02:00 hora de Lima) solo se ejecuta si el servicio está despierto a esa hora.
- **El disco es temporal:** los reportes de errores de importación y los archivos subidos se pierden al reiniciar. Las descargas del momento funcionan.
- Los servicios gratuitos no pueden ser *workers* ni tareas programadas aparte; por eso el programador corre dentro del mismo contenedor.

## Para usar con datos reales
Cambie el servicio web y la base a un plan de pago (en `render.yaml`, `plan:`) y active las copias de seguridad de la base en el panel de Render. El servicio ya no se duerme y la base deja de expirar. Verifique precios y condiciones vigentes en render.com/pricing.

## Si algo falla (revise la pestaña **Logs** del servicio)
| Síntoma | Causa probable | Solución |
|---|---|---|
| Despliegue fallido con «falta APP_KEY» | No se completó `APP_KEY` | Agregarla en **Environment** y volver a desplegar |
| La pantalla de acceso sale sin estilos | `APP_URL` con `http://` o distinto del servicio | Poner la dirección `https://` real del servicio |
| Error de conexión a la base al arrancar | La base aún se estaba creando | Esperar un minuto y **Manual Deploy > Clear build cache & deploy** |
| «No open ports detected» | `PORT` distinto del que sirve el contenedor | Dejar `PORT=8000` como en `render.yaml` |
| No puedo entrar con el administrador | `WMS_ADMIN_*` mal escritos o clave corta | Corregir en **Environment**; si el usuario ya existe, usar `wms:admin-reset` desde **Shell** |
| La primera visita tarda mucho | El servicio estaba dormido | Es normal en el plan gratuito |

## Cargar datos existentes (opcional)
Con la dirección **External Database URL** de `wms-db` (panel de Render) y las herramientas de PostgreSQL instaladas:
```
pg_restore --no-owner --no-privileges -d "<External Database URL>" respaldos/wms_AAAAMMDD_HHMMSS.dump
```
Haga esto antes del primer inicio de sesión del servicio, o detenga el servicio mientras restaura.
