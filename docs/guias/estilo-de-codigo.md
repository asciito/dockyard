# Estilo de código

Cómo se escribe el código de Dockyard para que se entienda al leerlo meses después, y qué herramientas lo comprueban. Sirve a quien escribe o revisa un cambio.

La referencia es Clean Code aplicado con criterio y la idea de simplicidad del Zen de Python: **explícito mejor que ingenioso**.

## Legibilidad

### Varias líneas claras antes que una densa

Nada de ternarios anidados, asignaciones dentro de condiciones ni cadenas largas de colecciones que haya que descifrar.

```php
// Mal: hay que leerlo dos veces.
if ($p = $this->find($slug) ? $this->load($slug) : null) { ... }

// Bien.
$project = $this->find($slug);

if ($project === null) {
    return;
}
```

Un `match (true)` con una condición por línea es una buena forma de sustituir un ternario anidado.

### Las optimizaciones se explican

Una optimización real se conserva. Si hace el código más difícil de leer, lleva un comentario que diga por qué existe; si no, el siguiente que la vea la quitará.

### Métodos pequeños con nombres honestos

Un método hace una cosa y su nombre dice cuál. Un método que escribe en disco no se llama como si solo leyera, y uno que puede lanzar un proceso no parece un *getter*.

Un número de líneas («unas 150 por componente») es una orientación, no una regla: no se parte un archivo solo para llegar a él. Un archivo largo es un problema cuando su tamaño no tiene razón.

### Sin parámetros booleanos que cambien el comportamiento

Un `true` en una llamada no dice nada a quien la lee. Se usan dos métodos o un enum:

```php
// Mal: ¿qué es true?
$report->render(true);

// Bien
$report->renderAsJson();
```

Los argumentos con nombre (`link($folder, https: true)`) ayudan cuando el booleano es un dato, no un modo de funcionar.

### Tipos y PHPDoc

- Todo parámetro y todo retorno llevan su tipo.
- PHPDoc en las clases y en los métodos que no son obvios. Prefiere un PHPDoc a un comentario dentro del método.
- Los arrays llevan su forma (`@return array{slug: string, port: int}`, `@param list<string> $files`). Si la forma crece o viaja entre capas, conviértela en un objeto.

### Los comentarios explican el porqué

El código ya dice qué hace. Un comentario dice lo que el código no puede decir: por qué se hace así y qué pasaría si no. No cita códigos de un registro interno (de lo que se acordó, de una auditoría o de una etapa del plan), que con el tiempo no llevan a ningún sitio: si el motivo importa, se escribe en palabras o se enlaza el documento de `docs/` que lo explica. Un ejemplo de la casa, en `NativeAppServiceProvider::boot()`:

```php
// native:run copies the project's storage/ over the app's on every
// launch, compiled views included, and the copies get a fresh date:
// Blade would take a view compiled from an older source as current.
Artisan::call('view:clear');
```

## PHP y Laravel

- Llaves siempre, también en un `if` de una línea.
- Promoción de propiedades en el constructor (`public function __construct(private readonly Docker $docker) {}`); sin constructores vacíos.
- Los casos de un enum en TitleCase (`AddonType::Postgres`).
- Inyección de dependencias en lugar de crear objetos a mano o pedirlos con `app()`. Hoy no todo el código lo cumple: quedan llamadas a `app()` en `NativeAppServiceProvider` y en algunos componentes Livewire.
- `config()` en lugar de `env()` fuera de `config/` (lo comprueba un [test de arquitectura](pruebas.md#reglas-de-arquitectura)).
- Rutas con nombre y `route()` para enlazarlas.
- Modelos Eloquent con sus *casts* (en la propiedad `$casts`, que es la que lee Larastan) y las consultas como *scopes* o métodos con nombre en el modelo, sin repositorios encima (ver [persistencia.md](../arquitectura/persistencia.md#las-tablas)).
- Los archivos nuevos de Laravel se crean con `php artisan make:…`, y una clase normal con `php artisan make:class`.

## Dónde va cada cosa

- **Toda la lógica pasa por [`App\Dockyard\Dockyard`](../../app/Dockyard/Dockyard.php)** (la [fachada](../glosario.md#fachada)). Los componentes [Livewire](../glosario.md#livewire) y los comandos solo orquestan: validan la entrada, llaman a la fachada y muestran el resultado.
- **Las acciones lentas no corren en la petición:** se lanzan como [operaciones](../glosario.md#operacion) con `operate()` y `Operations` (ver [operaciones.md](../arquitectura/operaciones.md)).
- **Todo proceso externo pasa por el facade `Process`**, para poder simularlo en los tests. Nunca `exec()`, `shell_exec()` ni parecidos.
- **El compose del usuario no se modifica:** lo que Dockyard necesita va en su [override](../glosario.md#override).
- **El [proyecto de Compose](../glosario.md#proyecto-de-compose) `dockyard` es solo del [router](../glosario.md#router).** Con `--remove-orphans`, otro uso borraría sus contenedores.
- **Los archivos generados no se editan a mano:** se cambian los [stubs](../glosario.md#stub) de `stubs/` (el compose del router, el Dockerfile de las miniaturas y los complementos) o `CaddyConfig`. Las personalizaciones del usuario van en `custom/`.

La primera y la tercera las vigilan en parte las [reglas de arquitectura](pruebas.md#reglas-de-arquitectura).

## Nombres e idioma

- **Vocabulario:** [proyecto](../glosario.md#proyecto), [servicio](../glosario.md#servicio) y proyecto de Compose no se mezclan. Un `$project` a secas es siempre un proyecto de Dockyard; el nombre para `-p` lleva el prefijo (`composeProjectName()`, `$composeProject`); un [alias de red](../glosario.md#alias-de-red) es `$alias`. Las reglas completas están en el [glosario](../glosario.md#reglas-de-vocabulario).
- **Idioma:** la interfaz, en español e inglés (la clave es el texto en inglés; el español vive en `lang/es.json`). El código, los comentarios, las excepciones, el CLI y los mensajes de commit, en inglés. La documentación, en español en `docs/` y en inglés en `docs/en/`, con la misma estructura.
- **Nombres descriptivos:** `isCaTrusted()`, no `ca()`.

## Interfaz

Toda interfaz nueva parte del [Design System](../diseno/README.md):

- Primero el patrón ([patrones.md](../diseno/patrones.md)), luego los componentes `<dock:…>` ([componentes.md](../diseno/componentes.md)).
- Solo [tokens](../glosario.md#token-de-diseno) semánticos ([fundamentos.md](../diseno/fundamentos.md)): `bg-surface`, `text-muted`, `gap-2`. Nada de colores de la paleta en crudo (`zinc-500`) ni valores arbitrarios (`p-[13px]`).
- `class` en un componente solo lo coloca (márgenes, ancho, posición); no cambia su aspecto.
- Los textos siguen [contenido.md](../diseno/contenido.md) y la vista cumple [accesibilidad.md](../diseno/accesibilidad.md).

Si falta un componente, una variante o un token, no se resuelve en la vista: se propone con el flujo de [Proponer un cambio](../diseno/README.md#proponer-un-cambio).

## Seguridad

Reglas que mantienen el [modelo de seguridad](../manual/seguridad.md). Un cambio que rompa alguna se explica en su *pull request* antes de escribirlo.

- Todo proceso externo pasa por `Process` con argumentos en un array. Nunca `exec()` ni `shell_exec()`.
- Lo que se lee de `~/.dockyard` se valida antes de usarlo como ruta, argumento o configuración.
- Los archivos de estado se escriben con `PrivateFile` o `JsonFile`, nunca con `file_put_contents` directo.
- Nada que publique un puerto lo hace fuera de `127.0.0.1`, salvo el router con el ajuste explícito.
- Una imagen o binario nuevo lleva versión exacta en `config/dockyard.php`, o suma SHA-256 si se descarga.
- Un comando con permisos de administrador no lee nada de un archivo que el usuario pueda cambiar.
- Una fórmula nueva entra en `Homebrew::FORMULAE`, no en un argumento que llegue de fuera.
- Los valores que entran en JavaScript van con `Js::from()` o `@js()`.

## Herramientas

| Herramienta | Qué formatea | Configuración |
|---|---|---|
| [Pint](https://laravel.com/docs/pint) | PHP | `pint.json`: el *preset* `laravel`, sin reglas extra. |
| [ESLint](https://eslint.org/) | JS | `eslint.config.js`: las reglas recomendadas; globales de navegador en `resources/js` y de Node en `resources/router/*.mjs` y `*.config.js`. |
| [Prettier](https://prettier.io/) | JS, CSS, HTML y Blade | `.prettierrc.json`: sangría de 4, comillas simples, 120 columnas, con `prettier-plugin-blade` y `prettier-plugin-tailwindcss` (ordena las clases de Tailwind). |
| [EditorConfig](https://editorconfig.org/) | Todo, en el editor | `.editorconfig`: UTF-8, LF, sangría de 4 espacios; 2 en YAML, salvo los compose, que llevan 4. |

| Comando | Qué hace |
|---|---|
| `composer lint` | Comprueba sin cambiar nada: `pint --test`, `eslint .` y `prettier --check` sobre `resources/` y los `*.config.js`. Lo ejecuta la CI. |
| `composer format` | Aplica el formato: `pint`, `eslint --fix` y `prettier --write`. |
| `vendor/bin/pint --dirty` | Pint solo sobre los archivos PHP cambiados. Los agentes lo usan con `--format agent`. |

Dos excepciones a Prettier:

- `.prettierignore` deja fuera `resources/router/errors/`: son plantillas de [Caddy](../glosario.md#caddy) (Go), no HTML, y Prettier reescribiría sus marcadores.
- `{{-- prettier-ignore --}}` antes de un elemento que muestra texto tal cual (con `whitespace-pre-line`), para que Prettier no cambie sus espacios ni sus saltos de línea. Hay ejemplos en `settings.blade.php`.
