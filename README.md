# ImportaTrack EC

![PHP](https://img.shields.io/badge/PHP-8.3-777BB4?logo=php&logoColor=white)
![Laravel](https://img.shields.io/badge/Laravel-12-FF2D20?logo=laravel&logoColor=white)
![PostgreSQL](https://img.shields.io/badge/PostgreSQL-producción-4169E1?logo=postgresql&logoColor=white)
![SQLite](https://img.shields.io/badge/SQLite-local-003B57?logo=sqlite&logoColor=white)
![Tailwind CSS](https://img.shields.io/badge/Tailwind_CSS-4-06B6D4?logo=tailwindcss&logoColor=white)
![Vite](https://img.shields.io/badge/Vite-7-646CFF?logo=vite&logoColor=white)
![PHPUnit](https://img.shields.io/badge/PHPUnit-81_pruebas-3C9CD7)
![GitHub Actions](https://img.shields.io/badge/CI%2FCD-GitHub_Actions-2088FF?logo=githubactions&logoColor=white)
[![Render](https://img.shields.io/badge/Render-en_l%C3%ADnea-46E3B7?logo=render&logoColor=white)](https://importatrack-ec.onrender.com)

Sistema web para que una agencia de carga gestione las importaciones de sus clientes hacia Ecuador. Calcula la **liquidación de importación** (CIF, Ad Valorem, FODINFA, IVA y costo unitario puesto en bodega) y el **indicador de cumplimiento** de tiempos con semáforo, y lo **anticipa** con una alerta temprana basada en el historial.

> Ingeniería Web (ISWZ3101) · Universidad de las Américas (UDLA) · Autor: Sebastián Almachi

**Aplicación en línea:** <https://importatrack-ec.onrender.com> (usuario `admin@importatrack.ec`, contraseña `ImportaTrack2026`)

## Tabla de contenidos

1. [Funcionalidades](#funcionalidades)
2. [Tecnologías](#tecnologías)
3. [Arquitectura MVC](#arquitectura-mvc)
4. [Requisitos del profesor y dónde están en el código](#requisitos-del-profesor-y-dónde-están-en-el-código)
5. [Rutas](#rutas)
6. [Requisitos previos](#requisitos-previos)
7. [Instalación y ejecución](#instalación-y-ejecución)
8. [Cómo usar la aplicación](#cómo-usar-la-aplicación)
9. [Base de datos](#base-de-datos)
10. [Pruebas](#pruebas)
11. [Despliegue en Render](#despliegue-en-render)
12. [Estructura del proyecto](#estructura-del-proyecto)
13. [Autor](#autor)

## Funcionalidades

| Rol | Qué hace |
|---|---|
| **Administrador** | Mantiene los catálogos que alimentan el Core y consulta todas las importaciones |
| **Operador** | Registra importaciones, sus productos y sus eventos de seguimiento en un **tablero por etapas** |
| **Cliente** (importador) | Consulta solo sus importaciones: estado, liquidación y pronóstico; usa el simulador |
| **Visitante** | Rastrea una carga con su código, sin iniciar sesión |

### Administración

| Módulo | Qué hace el Administrador |
|---|---|
| **Usuarios** | CRUD de administradores, operadores y clientes (importadores), con rol, empresa y RUC/cédula validado en el servidor |
| **Proveedores del exterior** | CRUD con país de origen (dropdown) |
| **Partidas arancelarias** | CRUD del arancel con su % Ad Valorem, con dropdown en cascada Sección → Capítulo |
| **Tasas de tributos** | Configura el IVA (15%) y el FODINFA (0,5%) que usa la liquidación |
| **Importaciones** | Consulta todas las importaciones con su liquidación, su semáforo de cumplimiento y su historial de eventos |

El **Core** vive en los modelos y ya se puede ver en las importaciones de demostración:

| Cálculo | Fórmula |
|---|---|
| CIF | FOB + flete + seguro |
| Ad Valorem | % de la partida arancelaria × CIF |
| FODINFA | 0,5% × CIF |
| IVA | 15% × (CIF + Ad Valorem + FODINFA) |
| Costo unitario puesto en bodega | (CIF + tributos + gastos locales) ÷ cantidad |
| Desviación de tiempos | (días reales − días estimados) ÷ días estimados |

El semáforo marca **A tiempo** si la desviación es 0 o menor, **Retraso leve** hasta 20% y **Retraso crítico** por encima de 20%.

**Simulador de importación en vivo** (Progreso 2, para Cliente y Operador): se elige la partida con el dropdown en cascada **Sección → Capítulo → Partida**, se escriben la cantidad, el FOB unitario, el flete, el seguro y los gastos locales, y el resultado se actualiza mientras se escribe:

- costo total puesto en bodega y costo por unidad;
- una **barra de composición** que muestra cuánto pesa cada parte del costo (mercadería, flete y seguro, Ad Valorem, FODINFA, IVA y gastos locales), con su tabla al lado;
- nada se guarda: el modelo arma una importación en memoria (`Import::simulation()`) y la liquida con los mismos métodos que una importación real.

El cálculo y la validación siempre los hace el servidor (`SimulationRequest`). JavaScript solo envía el formulario con `fetch` tras una pausa de 400 ms y pega el bloque de resultado que devuelve Laravel; sin JavaScript, el botón **Calcular** hace lo mismo recargando la página.

### Core (Progreso 2)

**Tablero del Operador.** Sus importaciones en 4 etapas: *Por embarcar* (Registrada), *En camino* (Embarcada, En tránsito), *En aduana* (Arribo, En aforo) y *Cerradas* (Liberada, Entregada). Desde el detalle de cada una:

- **Registra la importación**: cliente, proveedor, transporte e incoterm con dropdowns; recibe el código correlativo `IMP-AAAA-NNNN` y nace con su primer evento.
- **Agrega productos** eligiendo la partida con la cascada **Sección → Capítulo → Partida**; la liquidación se recalcula sola.
- **Registra eventos** de seguimiento. La carga **solo avanza** (no puede volver a un estado anterior), la fecha no puede ser futura ni anterior al último evento, y al entrar *En aforo* exige el canal que asignó la aduana. Embarcada, Liberada y Entregada llenan solas sus fechas.
- Una importación **liberada** tiene su liquidación cerrada: ya no se editan sus datos ni sus productos. Solo se elimina una importación recién registrada.
- La **fecha estimada de liberación** se fija al registrar la importación y ya no cambia después del embarque: es el compromiso con el que se mide el cumplimiento.

**Alerta temprana de retraso.** Mientras una carga embarcada no se libera, el sistema **pronostica su semáforo** con el retraso promedio de las importaciones ya liberadas del mismo transporte (`Import::forecast()`):

```
fecha esperada = embarque + días estimados × (1 + desviación promedio del historial)
```

Si hoy ya pasó la fecha estimada y la carga sigue sin liberarse, avisa **Plazo vencido** con los días de retraso. Por ejemplo, IMP-2026-0005 (aérea) debía liberarse el 12/12 y sigue en aforo: el tablero ya la marca como *Pronóstico: Retraso crítico* antes de que se libere.

**Panel del Cliente.** Ve solo sus importaciones (aunque cambie el número en la URL, recibe 403), con el avance de la carga en 7 pasos, la liquidación completa y el pronóstico.

**Rastreo público** (`/rastreo`). Cualquier persona con el código ve el estado, la línea de tiempo y el pronóstico, **sin montos, sin datos del cliente y sin notas internas**. Acepta el código en minúsculas o con espacios, y limita las consultas a 30 por minuto.

## Tecnologías

| Capa | Tecnología | Para qué se usa |
|---|---|---|
| Lenguaje | PHP 8.3 | Lógica del servidor |
| Framework | Laravel 12 | Patrón MVC, rutas, validación y autenticación |
| ORM | Eloquent | Modelos, relaciones, migraciones y seeders |
| Base de datos | PostgreSQL (producción) y SQLite (local y pruebas) | Persistencia; se cambia solo con `DB_CONNECTION` |
| Vistas | Blade | Plantillas HTML semánticas con layouts y componentes |
| Estilos | Tailwind CSS 4 | Diseño Mobile First (360 px primero, luego `md:`) con tokens de diseño en `@theme` |
| Tipografía | IBM Plex Sans e IBM Plex Mono | Interfaz legible y cifras con `tabular-nums`, alineadas por columna |
| Empaquetado | Vite 7 | Compila y minifica el CSS y el JS |
| JavaScript | Vanilla ES6 (`fetch`) | Dropdowns en cascada y simulador en vivo; sin frameworks |
| CI/CD | GitHub Actions | Corre las pruebas en cada push y despliega en Render solo si pasan |
| Pruebas | PHPUnit 11 | 81 pruebas unitarias y funcionales (SQLite y PostgreSQL) |
| Despliegue | Docker (PHP 8.3 + Apache) en Render | Producción |

## Arquitectura MVC

El flujo siempre es el estándar de Laravel: **ruta → controlador → FormRequest → modelo Eloquent → vista Blade**.

| Capa | Responsabilidad | Archivos |
|---|---|---|
| **Modelo** | Estructura, relaciones y cálculos del Core | `app/Models/`: `Role`, `User`, `Supplier`, `TaxRate`, `TariffSection`, `TariffChapter`, `TariffItem`, `Import`, `ImportItem`, `TrackingEvent` · `app/Enums/`: `ImportStatus`, `CustomsChannel`, `TransportMode`, `Compliance` · `app/Support/Money.php` |
| **Vista** | Solo presentación | `resources/views/layouts/` (`app`, `guest`) · `resources/views/components/` (`button`, `input`, `field`, `form-actions`, `table`, `panel`, `badge`, `status-badge`, `compliance-badge`, `cifra`, `page-header`, `nav-link`, `delete-button`, `empty`) · `resources/views/partials/` (`head`, `flash`) · `resources/views/admin/` (una carpeta por módulo) · `resources/views/operator/imports/` (`index` = tablero, `form`, `show`) · `resources/views/client/imports/` (`index`, `show`) · `resources/views/tracking/index.blade.php` · `resources/views/imports/` (piezas compartidas: `_summary`, `_liquidation`, `_details`, `_events`) · `resources/views/simulator/` (`index`, `_result`) · `resources/views/auth/login.blade.php` · componentes del Core: `forecast`, `import-progress`, `tariff-cascade` |
| **Controlador** | Flujo de cada petición | `app/Http/Controllers/Admin/`: `DashboardController`, `UserController`, `SupplierController`, `TariffItemController`, `TariffChapterController`, `TaxRateController`, `ImportController` · `app/Http/Controllers/Auth/LoginController.php` · `app/Http/Controllers/Operator/`: `ImportController`, `ImportItemController`, `TrackingEventController` · `app/Http/Controllers/Client/ImportController.php` · `app/Http/Controllers/`: `HomeController`, `SimulatorController`, `TariffCatalogController`, `TrackingController` |
| Validación | Reglas del servidor | `app/Http/Requests/Admin/`: `UserRequest`, `SupplierRequest`, `TariffItemRequest`, `TaxRateRequest`, `ImportFilterRequest` · `app/Http/Requests/Auth/LoginRequest.php` · `app/Http/Requests/Operator/`: `ImportRequest`, `ImportItemRequest`, `TrackingEventRequest` · `app/Http/Requests/`: `SimulationRequest`, `TrackingSearchRequest` · `app/Http/Requests/Concerns/` (reglas compartidas: cascada y coma decimal) · `app/Rules/EcuadorianId.php` |
| Rutas | Definen las URL | `routes/web.php` |
| Seguridad | Acceso por rol y por dueño | `app/Http/Middleware/EnsureRole.php` (`role:ADMIN`, `role:OPERADOR`, `role:CLIENTE`) · `Import::isOperatedBy()` y `Import::belongsToClient()`: cada operador y cada cliente solo tocan sus importaciones |

Los cálculos están en los modelos, como en el diagrama de clases:

- `Import`: `totalFob()`, `calculateCif()`, `calculateTaxes()`, `calculateLandedCost()`, `calculateDeviation()`, `getCompliance()`, `liquidation()`
- `Import` (Core del Progreso 2): `register()` (alta con código correlativo y primer evento, en una transacción), `registerEvent()` (evento + estado + fechas, en una transacción), `acceptsChanges()`, `historicalDeviationByMode()` y `forecast()` (alerta temprana), `simulation()` y `costBreakdown()` (simulador)
- `ImportStatus`: `following()` (estados a los que se puede avanzar), `reached()`, `step()`, `phase()` (etapa del tablero)
- `ImportItem`: `fobTotal()`, `calculateCif()`, `calculateAdValorem()`, `calculateFodinfa()`, `calculateIva()`, `liquidate()`
- `App\Support\Money`: trabaja en centavos enteros para no perder precisión (15% de 2.408,90 da 361,34 y no 361,33) y reparte el flete entre los productos sin perder centavos.

## Requisitos del profesor y dónde están en el código

### 1. Dato sensible validado en el back-end: RUC / cédula

El RUC del importador se valida **en el servidor** antes de guardarse. El formulario usa `novalidate` y no hay validación de RUC en JavaScript: aunque se desactive el JS o se envíe la petición con Postman, un RUC inválido no llega a la base de datos.

- `app/Rules/EcuadorianId.php`: regla propia con el algoritmo ecuatoriano:
  - **Cédula y RUC de persona natural** (tercer dígito 0-5): módulo 10, coeficientes 2,1,2,1…
  - **RUC de sociedad privada** (tercer dígito 9): módulo 11, coeficientes 4,3,2,7,6,5,4,3,2
  - **RUC del sector público** (tercer dígito 6): módulo 11, coeficientes 3,2,7,6,5,4,3,2
  - Revisa también el código de provincia (01-24 o 30) y el establecimiento (001…).
- `app/Http/Requests/Admin/UserRequest.php`: aplica la regla. Si el rol es **Cliente**, exige RUC de 13 dígitos y empresa, y controla que el RUC no se repita.
- `tests/Unit/EcuadorianIdTest.php` y `tests/Feature/UserValidationTest.php`: pruebas con identificaciones válidas, alteradas y enviadas de forma manipulada.

### 2. Claves foráneas con dropdowns en cascada

Ninguna clave foránea se escribe a mano: el rol del usuario, el cliente y el proveedor de una importación, y los filtros por cliente, proveedor o sección son dropdowns. El servidor además comprueba que el cliente elegido tenga de verdad el rol Cliente. La cascada sigue la estructura del **Arancel del Ecuador**:

```
Sección (I … XXI)  →  Capítulo (01 … 97)  →  Partida (10 dígitos)
```

Al crear una partida se elige la **sección** y el dropdown de **capítulos** se llena solo con los de esa sección.

- `routes/web.php`: ruta `GET /admin/tariff-sections/{section}/chapters`
- `app/Http/Controllers/Admin/TariffChapterController.php`: devuelve los capítulos en JSON
- `resources/js/app.js`: `initCascades()` hace el `fetch` y llena el `<select>` hijo
- `app/Http/Requests/Admin/TariffItemRequest.php`: el servidor **vuelve a validar** que el capítulo pertenezca a la sección y que el código empiece con los 2 dígitos del capítulo
- Si el servidor rechaza el formulario, el controlador devuelve los capítulos ya cargados, así que el dropdown funciona aunque el JS no cargue

El **simulador** usa la cascada completa de tres niveles, **Sección → Capítulo → Partida**, con la misma función `initCascades()` encadenada (al llenarse los capítulos, avisan y se actualizan las partidas):

- `routes/web.php`: rutas `GET /arancel/secciones/{section}/capitulos` y `GET /arancel/capitulos/{chapter}/partidas` (solo lectura, para Cliente y Operador)
- `app/Http/Controllers/TariffCatalogController.php`: devuelve capítulos y partidas en JSON
- `app/Http/Requests/SimulationRequest.php`: el servidor comprueba que el capítulo sea de la sección y que la partida sea del capítulo

El formulario de **productos** del Operador usa la misma cascada de tres niveles: las dos pantallas comparten el componente `resources/views/components/tariff-cascade.blade.php` y las mismas reglas de validación (`app/Http/Requests/Concerns/ValidatesTariffCascade.php`).

En el simulador y en los productos del Operador solo aparecen las secciones y los capítulos que tienen partidas cargadas, para no ofrecer opciones vacías. El Administrador sí ve el arancel completo, porque es quien carga las partidas nuevas.

## Rutas

Todas están en `routes/web.php`. Las de `/admin` exigen rol Administrador; las de `/operador`, rol Operador; las de `/cliente`, rol Cliente; las de `/simulador`, rol Cliente u Operador; las de `/arancel`, solo sesión iniciada; y las de `/rastreo` son públicas.

| Método | URL | Controlador | Qué hace |
|---|---|---|---|
| GET | `/login` | `LoginController@create` | Formulario de inicio de sesión |
| POST | `/login` | `LoginController@store` | Inicia sesión (máximo 10 intentos por minuto) |
| POST | `/logout` | `LoginController@destroy` | Cierra la sesión |
| GET | `/` | `HomeController` | Envía a cada usuario al área de su rol |
| GET | `/admin` | `DashboardController` | Panel de administración |
| GET, POST | `/admin/users` | `UserController@index`, `@store` | Lista y crea usuarios |
| GET | `/admin/users/create` · `/admin/users/{user}/edit` | `UserController@create`, `@edit` | Formularios |
| PUT, DELETE | `/admin/users/{user}` | `UserController@update`, `@destroy` | Actualiza y elimina |
| … | `/admin/suppliers` | `SupplierController` | CRUD de proveedores (mismas 6 rutas) |
| … | `/admin/tariff-items` | `TariffItemController` | CRUD de partidas (mismas 6 rutas) |
| GET | `/admin/tariff-sections/{section}/chapters` | `TariffChapterController@bySection` | Capítulos de una sección en JSON (cascada) |
| GET | `/admin/tax-rates` | `TaxRateController@index` | Tasas vigentes |
| GET | `/admin/tax-rates/{taxRate}/edit` | `TaxRateController@edit` | Formulario de una tasa |
| PUT | `/admin/tax-rates/{taxRate}` | `TaxRateController@update` | Guarda la tasa |
| GET | `/admin/imports` | `ImportController@index` | Lista de importaciones con filtros |
| GET | `/admin/imports/{import}` | `ImportController@show` | Liquidación, semáforo e historial |
| GET | `/operador` | `Operator\ImportController@index` | Tablero por etapas |
| GET, POST | `/operador/importaciones/create` · `/operador/importaciones` | `@create`, `@store` | Registra una importación |
| GET | `/operador/importaciones/{import}` | `@show` | Detalle con formularios de eventos y productos |
| GET, PUT | `/operador/importaciones/{import}/edit` · `/operador/importaciones/{import}` | `@edit`, `@update` | Edita los datos generales |
| DELETE | `/operador/importaciones/{import}` | `@destroy` | Elimina (solo si está Registrada) |
| POST, DELETE | `/operador/importaciones/{import}/productos` · `…/productos/{item}` | `ImportItemController@store`, `@destroy` | Agrega y quita productos |
| POST | `/operador/importaciones/{import}/eventos` | `TrackingEventController@store` | Registra un evento y avanza el estado |
| GET | `/cliente/importaciones` · `/cliente/importaciones/{import}` | `Client\ImportController@index`, `@show` | Las importaciones del cliente |
| GET | `/rastreo` · `/rastreo/consultar?codigo=…` | `TrackingController@index`, `@show` | Rastreo público (30 consultas por minuto) |
| GET | `/simulador` | `SimulatorController@create` | Formulario del simulador (Cliente y Operador) |
| GET | `/simulador/calcular` | `SimulatorController@calculate` | Calcula sin guardar: página completa, o solo el bloque de resultado si lo pide `fetch` |
| GET | `/arancel/secciones/{section}/capitulos` | `TariffCatalogController@chapters` | Capítulos de una sección en JSON (cascada del simulador) |
| GET | `/arancel/capitulos/{chapter}/partidas` | `TariffCatalogController@items` | Partidas de un capítulo en JSON (cascada del simulador) |

Para verlas todas: `php artisan route:list`.

## Requisitos previos

- Windows 10 u 11
- [Laravel Herd](https://herd.laravel.com), que instala PHP 8.3 o superior, Composer y Node.js
- Git

No hace falta instalar un servidor de base de datos: en local se usa SQLite, que es un archivo.

## Instalación y ejecución

### Opción rápida: un solo comando

En PowerShell:

```powershell
git clone https://github.com/S3B4XX/ImportaTrack-EC.git
cd ImportaTrack-EC
composer run setup
php -S 127.0.0.1:8000 -t public
```

`composer run setup` instala las dependencias de PHP y de JavaScript, crea el `.env` con su clave, crea la base SQLite con los datos de demostración y compila los estilos. Después abre <http://127.0.0.1:8000>.

### Paso a paso

Son los mismos pasos que ejecuta `composer run setup`, uno por uno:

1. Clona el repositorio y entra a la carpeta:
   ```powershell
   git clone https://github.com/S3B4XX/ImportaTrack-EC.git
   cd ImportaTrack-EC
   ```
2. Instala las dependencias de PHP:
   ```powershell
   composer install
   ```
3. Instala las dependencias de JavaScript y compila los estilos:
   ```powershell
   npm install
   npm run build
   ```
4. Crea tu archivo de configuración y la clave de la aplicación:
   ```powershell
   copy .env.example .env
   php artisan key:generate
   ```
5. Crea el archivo de la base de datos SQLite:
   ```powershell
   New-Item database\database.sqlite -ItemType File
   ```
6. Crea las tablas y carga los datos de demostración:
   ```powershell
   php artisan migrate --seed
   ```
7. Levanta la aplicación:
   ```powershell
   php -S 127.0.0.1:8000 -t public
   ```
8. Abre <http://127.0.0.1:8000> en el navegador.

> Se usa `php -S` y no `php artisan serve` porque en Windows este último puede fallar con el error "Unable to start curl module".

Para volver a dejar la base como al inicio: `php artisan migrate:fresh --seed`.

Mientras editas vistas o estilos, `composer run dev` levanta el servidor y Vite a la vez, y la página se actualiza sola al guardar. Si después de usarlo la página aparece sin estilos, borra el archivo `public/hot` y vuelve a ejecutar `npm run build`.

## Cómo usar la aplicación

Ábrela en línea en <https://importatrack-ec.onrender.com> o en local en <http://127.0.0.1:8000> (ver [Instalación y ejecución](#instalación-y-ejecución)).

Usuarios de demostración (todos con la contraseña `ImportaTrack2026`):

| Rol | Correo | Qué puede ver |
|---|---|---|
| Administrador | `admin@importatrack.ec` | Todo el panel de administración |
| Operador | `operador@importatrack.ec` | Tablero de sus importaciones y simulador |
| Cliente | `compras@importadoraandina.ec` | Sus importaciones (IMP-0001, 0003 y 0004) y el simulador |
| Cliente | `logistica@tecnoparts.ec` | Sus importaciones (IMP-0002 y 0006) y el simulador |
| Cliente | `jorge.salazar@gmail.com` | Su importación (IMP-0005) y el simulador |

Recorrido sugerido con el Administrador:

1. **Usuarios → Nuevo usuario**: elige el rol Cliente y escribe un RUC con el dígito verificador incorrecto (por ejemplo `1798765431001`). El servidor lo rechaza y muestra el error junto al campo.
2. **Partidas → Nueva partida**: elige una sección y observa cómo se cargan solo sus capítulos (dropdown en cascada).
3. **Importaciones → IMP-2026-0001**: es el ejemplo de la especificación. Su costo puesto en bodega es **$13.649,78** (36,5% sobre el FOB) y su desviación es de 13,3%, que corresponde a **Retraso leve**.
4. **Tasas**: cambia el IVA y vuelve a la importación; la liquidación usa el nuevo valor.

Recorrido sugerido con el Operador (`operador@importatrack.ec`):

1. **Tablero**: IMP-2026-0003 y 0005 ya muestran *Pronóstico: Retraso crítico* con *Plazo vencido* (alerta temprana).
2. **Nueva importación**: elige cliente, proveedor, transporte y una fecha estimada; recibe el código `IMP-2026-0007`.
3. En el detalle, **agrega un producto** con la cascada Sección → Capítulo → Partida y mira cómo aparece la liquidación.
4. **Registra el evento** *Embarcada*: la carga avanza al paso 2 de 7 y aparece el pronóstico. Prueba *En aforo* sin canal: el servidor lo rechaza.

Recorrido sugerido con un Cliente (`compras@importadoraandina.ec`):

1. **Mis importaciones**: solo aparecen las suyas, con su costo en bodega y su semáforo o pronóstico. En IMP-2026-0003, el botón *Rastreo para compartir* abre la versión pública.
2. **Simulador**: elige la sección XVI, el capítulo 84 y la partida 8471.50.00.00 (servidores, Ad Valorem 5%).
3. Escribe cantidad `10`, FOB unitario `800`, flete `640`, seguro `80` y gastos locales `240`. El resultado aparece mientras escribes: **$10.819,54** en total y **$1.081,95** por unidad, igual que los servidores en la liquidación real de IMP-2026-0001.
4. Escribe `abc` en el FOB: el servidor lo rechaza y el error aparece junto al campo sin recargar la página.

Sin iniciar sesión: en el login, **Rastréala con su código** y escribe `imp-2026-0005`. Muestra el avance y la línea de tiempo, sin montos ni datos del cliente.

## Base de datos

| Entorno | Motor | Dónde está | Configuración |
|---|---|---|---|
| Local (Windows) | SQLite | Archivo `database/database.sqlite` | `DB_CONNECTION=sqlite` en `.env` |
| Pruebas | SQLite en memoria | No guarda nada en disco | `phpunit.xml` |
| Producción (Render) | PostgreSQL | Base gratuita de Render (`importatrack-db`) | `DB_CONNECTION=pgsql` y `DB_URL` |

El código es el mismo en los dos motores: solo cambia `DB_CONNECTION`. Las migraciones usan únicamente el constructor de esquemas de Laravel, sin SQL propio de ningún motor.

Tablas del proyecto: `roles`, `users`, `suppliers`, `tax_rates`, `tariff_sections`, `tariff_chapters`, `tariff_items`, `imports`, `import_items` y `tracking_events`. Laravel agrega `sessions`, `cache` y `jobs`.

```mermaid
erDiagram
    roles ||--o{ users : role_id
    users ||--o{ imports : client_id
    users ||--o{ imports : operator_id
    suppliers ||--o{ imports : supplier_id
    imports ||--o{ import_items : import_id
    imports ||--o{ tracking_events : import_id
    users ||--o{ tracking_events : user_id
    tariff_sections ||--o{ tariff_chapters : tariff_section_id
    tariff_chapters ||--o{ tariff_items : tariff_chapter_id
    tariff_items ||--o{ import_items : tariff_item_id
    tax_rates {
        string code "IVA, FODINFA"
        decimal rate
        date valid_from
    }
```

Los montos son `decimal(12,2)` y las tasas `decimal(5,2)`. El estado, el canal de aforo y el modo de transporte son columnas `enum`: Laravel las crea como texto con una restricción que solo acepta los valores de la lista.

El seeder carga 3 roles, 5 usuarios, 4 proveedores, las 21 secciones y 96 capítulos del arancel, 36 partidas y 6 importaciones de ejemplo: una en cada etapa del tablero, y tres liberadas que sirven de historial para la alerta temprana.

## Pruebas

```powershell
php artisan test
```

Son 81 pruebas, y pasan igual en SQLite y en PostgreSQL:

- **Administración**: validación de RUC/cédula, cascada Sección → Capítulo, permisos por rol, tasas.
- **Liquidación**: el ejemplo de la especificación ($13.649,78) y el reparto sin perder centavos.
- **Operador**: código correlativo, cliente con rol Cliente, estados que solo avanzan, reglas de fecha y canal de aforo, liquidación cerrada al liberar, fecha estimada fija tras el embarque, importaciones ajenas (403) y productos ajenos (404).
- **Cliente y rastreo**: cada cliente ve solo lo suyo; el rastreo no muestra montos, cliente ni notas.
- **Alerta temprana**: promedio del historial, pronóstico antes del retraso y plazo vencido.
- **Simulador**: mismo resultado que la liquidación real, no guarda nada, responde a `fetch` y solo ofrece capítulos con partidas.

Corren en SQLite en memoria, así que no tocan tu base local.

## Despliegue en Render

La aplicación está publicada en **<https://importatrack-ec.onrender.com>**. Cada `git push` a la rama `main` pasa por las pruebas de GitHub Actions y, si están en verde, se vuelve a desplegar (ver [CI/CD](#cicd-con-github-actions)).

El repositorio trae `Dockerfile` (PHP 8.3 + Apache) y `render.yaml`. Para desplegarla desde cero:

1. Genera una clave con `php artisan key:generate --show` y cópiala.
2. En [Render](https://render.com) elige **New → Blueprint** y conecta este repositorio.
3. Cuando lo pida, pega la clave en `APP_KEY` y crea el Blueprint. Render crea la base PostgreSQL y el servicio web.
4. En cada arranque el contenedor ejecuta las migraciones y carga los datos iniciales **solo si la base está vacía** (`php artisan app:bootstrap`).

### CI/CD con GitHub Actions

`.github/workflows/ci.yml` corre en cada `push` y *pull request*:

1. **Pruebas**: instala PHP 8.3 y las dependencias, y ejecuta `php artisan test` con SQLite en memoria.
2. **Despliegue**: solo si las pruebas pasaron y el push fue a `main`, llama al *Deploy Hook* de Render. Así nunca se publica una versión con pruebas en rojo.

Para activar el despliegue desde GitHub Actions:

1. En Render, abre el servicio → **Settings → Deploy Hook** y copia la URL.
2. En GitHub, **Settings → Secrets and variables → Actions → New repository secret**: nombre `RENDER_DEPLOY_HOOK_URL`, valor la URL copiada.
3. En Render, cambia **Auto-Deploy** a **No**, para que solo despliegue el flujo de GitHub.

> Límites del plan gratuito de Render: el servicio se duerme tras unos minutos sin uso, así que la primera visita puede tardar cerca de un minuto; y la base PostgreSQL gratuita expira 30 días después de creada.

## Estructura del proyecto

```
ImportaTrack-EC/
├── app/
│   ├── Enums/                  # Estados, canal de aforo, transporte y semáforo de cumplimiento
│   ├── Http/
│   │   ├── Controllers/        # Admin/, Operator/, Client/, Auth/ y los públicos (Home, Simulator, TariffCatalog, Tracking)
│   │   ├── Middleware/         # EnsureRole: permite el acceso según el rol
│   │   └── Requests/           # FormRequests: toda la validación del servidor (Admin/, Operator/, Auth/, Concerns/)
│   ├── Models/                 # Modelos Eloquent con relaciones y cálculos del Core
│   ├── Rules/                  # EcuadorianId: validación de RUC y cédula
│   └── Support/                # Money: operaciones con dinero en centavos
├── config/
│   └── catalogs.php            # Listas fijas para dropdowns (países, incoterms)
├── database/
│   ├── migrations/             # Definición de las tablas
│   ├── seeders/                # Datos iniciales y arancel
│   └── database.sqlite         # Base local (no se sube al repositorio)
├── docker/
│   └── entrypoint.sh           # Arranque del contenedor en Render
├── lang/es/                    # Mensajes de validación y errores en español
├── public/                     # Punto de entrada (index.php) y assets compilados
├── resources/
│   ├── css/app.css             # Tailwind: tokens de diseño (@theme) y tipografía
│   ├── js/app.js               # JavaScript vanilla: dropdowns en cascada y simulador en vivo
│   └── views/
│       ├── layouts/            # app (con sesión) y guest (login)
│       ├── components/         # x-button, x-input, x-field, x-table, x-badge, x-cifra… (estilo centralizado)
│       ├── partials/           # head y mensajes flash
│       ├── auth/               # Login
│       ├── admin/              # Una carpeta de vistas por módulo
│       ├── operator/imports/   # Tablero, formulario y detalle del Operador
│       ├── client/imports/     # Lista y detalle del Cliente
│       ├── imports/            # Piezas que comparten los tres roles: resumen, liquidación, datos y eventos
│       ├── tracking/           # Rastreo público
│       └── simulator/          # Simulador: formulario (index) y bloque de resultado (_result)
├── routes/
│   ├── web.php                 # URL de la aplicación
│   └── console.php             # Comando app:bootstrap (migrar y sembrar en el arranque)
├── tests/
│   ├── Feature/                # Pruebas de pantallas y validaciones
│   └── Unit/                   # Pruebas de EcuadorianId y Money
├── .github/workflows/ci.yml    # CI/CD: pruebas en cada push y despliegue en Render si pasan
├── Dockerfile                  # Imagen de producción: PHP 8.3 + Apache
├── render.yaml                 # Servicio web y base PostgreSQL en Render
├── vite.config.js              # Compilación de CSS y JS
└── .env.example                # Plantilla de configuración
```

## Autor

**Sebastián Almachi**
Estudiante de Ingeniería de Software · Universidad de las Américas (UDLA), Ecuador
Ingeniería Web (ISWZ3101)
GitHub: [@S3B4XX](https://github.com/S3B4XX)
