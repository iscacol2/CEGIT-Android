# CEGIT Futurista 5.5 — Proyecto Android independiente

Esta carpeta contiene el proyecto Android Studio de la adaptación móvil de CEGIT Futurista 5.5.

## Qué es esta adaptación

La aplicación es local e independiente: la interfaz se carga desde los recursos incluidos en el APK y los datos se guardan en una base SQLite privada del teléfono. No requiere XAMPP, Apache, PHP, MySQL, una computadora ni un servidor externo.

- **Versión:** 5.5.0 Android.
- **Android mínimo:** Android 6.0 (API 23).
- **Destino de compilación:** Android 15 / API 35.
- **Lenguaje nativo:** Kotlin.
- **Interfaz:** HTML/CSS/JavaScript local en WebView, adaptada a teléfonos y tablets.
- **Base de datos:** SQLite local `cegit_futurista.db`.
- **Conectividad:** solo se usa Internet si el usuario solicita consultar la tasa BCV.

## Primer acceso

- Usuario: `admin`
- Contraseña inicial: `admin`

La contraseña se almacena como hash PBKDF2 con sal aleatoria. Cambia la contraseña desde **Usuarios y clave** después del primer acceso. La primera instalación crea la configuración y el administrador; no precarga cuentas, categorías, personas ni movimientos de ejemplo.

## Módulos incluidos

- Inicio de sesión local.
- Tablero con ingresos, egresos, balance y saldos calculados por cuenta.
- Registro, modificación, búsqueda, filtros por tipo/fecha y eliminación de movimientos.
- Cuentas con saldo inicial y saldo calculado; edición y eliminación protegida si tiene movimientos asociados.
- Categorías y personas; alta, edición y eliminación.
- Detalle por cuenta.
- Resumen de ingresos y egresos.
- Doble visualización USD / Bs. y tasa de registro histórica por movimiento.
- Tasa de cambio manual y consulta opcional al BCV.
- Identificación, símbolos monetarios, tema y modo oscuro/claro.
- Cambio de contraseña y alta de usuarios.
- Exportación de movimientos a CSV compatible con Excel.
- Exportación e importación de respaldos JSON.
- Impresión mediante el servicio de impresión Android.
- Copia automática privada de seguridad después de cada cambio de datos.

## Compilar el APK

Se necesita Android Studio actualizado, JDK 17 o superior y Android SDK Platform 35. El entorno donde se preparó este proyecto no tiene Android SDK ni Gradle instalados, por lo que no se ha podido generar ni probar un APK desde aquí.

1. Descomprime `CEGIT_Android_Proyecto.zip`.
2. Abre Android Studio y selecciona **Open** sobre la carpeta `CEGIT_Android`.
3. Acepta la sincronización de Gradle e instala Android SDK Platform 35 si Android Studio lo solicita.
4. Espera a que finalice la sincronización.
5. Selecciona **Build > Build Bundle(s) / APK(s) > Build APK(s)**.
6. Android Studio generará el APK de depuración en `app/build/outputs/apk/debug/app-debug.apk`.
7. Para distribuirlo formalmente, configura una firma de publicación desde **Build > Generate Signed Bundle / APK**.

También puede compilarse desde una terminal con Gradle 8.9 o compatible con Android Gradle Plugin 8.7.3:

```bash
gradle assembleDebug
```

## Datos y respaldos

La base de datos vive en el almacenamiento privado de la aplicación. Desinstalar la app puede eliminar esos datos. Antes de desinstalar o cambiar de teléfono, entra en **Respaldos y utilidades** y exporta un JSON a una ubicación segura. Para recuperar la información, usa **Restaurar respaldo**.

El archivo de respaldo contiene la información de usuarios, incluyendo sus hashes de contraseña; trátalo como información privada.

## Diferencias y notas de alcance

- La base original MySQL se reemplazó por SQLite; no hay sincronización entre teléfonos. Cada instalación mantiene sus propios datos.
- La consulta BCV depende de que el sitio oficial esté accesible y puede cambiar su estructura; la tasa manual sigue disponible.
- La exportación se entrega como CSV separado por punto y coma, que Excel puede abrir; no es un archivo XLSX nativo.
- El respaldo automático interno se actualiza después de cada operación de escritura. La exportación externa periódica debe hacerse desde el módulo de respaldos.
- La carpeta `original_php_mysql/` conserva una copia de los ocho archivos recibidos para referencia; no se ejecutan dentro de Android.

## Estructura

```text
CEGIT_Android/
├── app/
│   └── src/main/
│       ├── AndroidManifest.xml
│       ├── assets/index.html
│       └── java/com/cegit/futurista/
│           ├── MainActivity.kt
│           └── Database.kt
├── original_php_mysql/   # copia del ZIP PHP/MySQL original
├── build.gradle
├── settings.gradle
└── README.md
```
