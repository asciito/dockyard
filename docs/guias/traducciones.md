# Traducciones

Cómo se escribe un texto de la interfaz para que salga en español y en inglés, cómo llega traducido un mensaje del dominio y cómo se añade otro idioma. Sirve a quien cambia una pantalla, un mensaje de error o una página del router.

La interfaz (ventana, panel de la barra de menús, notificaciones, diálogos y páginas de error del [router](../glosario.md#router)) sale en español o en inglés: el del sistema, o el que se elige en Ajustes → Idioma. El CLI, los logs y las excepciones están siempre en inglés. Cómo se escribe cada texto en los dos idiomas (voz, vocabulario, puntuación) está en [diseno/contenido.md](../diseno/contenido.md).

## Cómo funciona

- **La clave es la frase en inglés** y [`lang/es.json`](../../lang/es.json) tiene su traducción, como es costumbre en Laravel: así las excepciones, ya en inglés, sirven de clave. No hay `lang/en.json`: un texto sin traducción sale tal cual, en inglés.
- **El idioma se decide en cada petición.** El middleware `ApplyLocale` aplica el que da `App\Desktop\Localization`: el ajuste `locale` y, con «Sistema», el idioma del sistema si es español o inglés, o si no `APP_LOCALE` (español, el que fija el `.env` por defecto). El supervisor y las notificaciones lo aplican al escribirse.
- **Los tests de [`tests/Feature/TranslationsTest.php`](../../tests/Feature/TranslationsTest.php)** buscan las claves en el código y fallan si una no tiene traducción, si una traducción ya no la usa nadie, si una traducción pierde un marcador de su clave o si una vista escribe texto visible fuera de `__()`. Además renderizan cada pantalla en los dos idiomas y fallan si muestra una frase del otro.
- **Los formularios** validan con los mensajes de Laravel en inglés y con los de [`lang/es/validation.php`](../../lang/es/validation.php) en español. Los nombres de los campos están en los `attributes` de ese archivo y de [`lang/en/validation.php`](../../lang/en/validation.php), por la propiedad del componente: un campo nuevo va en los dos, o el inglés lo nombraría por su propiedad («new port»).

## Añadir un texto a la interfaz

1. Escríbelo en inglés dentro de `__()`, con el vocabulario de [contenido.md](../diseno/contenido.md#vocabulario):

   ```blade
   <dock:button wire:click="start">{{ __('Start') }}</dock:button>
   <dock:field :label="__('Web service')">…</dock:field>
   ```

   En un componente Livewire, igual: `$this->notify(__('Copied .env'))`.

2. Añade la pareja a `lang/es.json`, en orden alfabético:

   ```json
   "Web service": "Servicio web",
   ```

3. Ejecuta `vendor/bin/pest tests/Feature/TranslationsTest.php`.

Reglas:

- **Frases completas, nunca trozos que se concatenan.** El orden de las palabras cambia entre idiomas. Lo que varía va en un marcador: `__('Started :name', ['name' => $project->name])` y `"Started :name": "Se inició :name"`. La traducción conserva los mismos marcadores (el test lo comprueba).
- **Plurales con `trans_choice()`:** `trans_choice('{1} :count project|[2,*] :count projects', $total)` y, en `lang/es.json`, la misma estructura: `"{1} :count proyecto|[2,*] :count proyectos"`.
- **Frases con código dentro** (una red, un archivo): `InlineCode::sentence('Deletes the :volume volume and starts again empty.', ['volume' => $volume])`, en el componente. Traduce la frase, escapa cada valor y pone en `<code>` los del segundo argumento; la vista la pinta con `{{ }}`.
- **No se traducen** los nombres propios y técnicos (Dockyard, Docker, HTTPS, TablePlus…), ni lo que el usuario escribe o copia (rutas, comandos, nombres de servicio, la red `default`). Una vista puede escribir esos nombres sin `__()`; la lista está en el test (`UNTRANSLATED_WORDS`). Un nombre técnico que se muestra como texto de la interfaz (Compose, Caddy, Vite) sí pasa por `__()`, con una entrada idéntica en `lang/es.json`. Un texto que pasa por `__()` y es igual en los dos idiomas («Bucket», «SMTP») va también en `lang/es.json`, con el mismo valor: así el test sabe que no falta.
- **La galería** (`/gallery`) traduce sus títulos y sus explicaciones, pero no sus datos de ejemplo; el test de las vistas no la mira (`SAMPLE_VIEWS`).
- **Los textos que dependen del sistema** («Finder», «barra de menús», «⌘Q») van como marcadores (`:file_manager`, `:tray`, `:quit_shortcut`); se rellenan con los de macOS, el único sistema de Dockyard.
- **Las fechas y horas** pasan por `App\View\LocalTime`, que usa la zona del equipo y el formato del idioma; `diffForHumans()` ya sigue el idioma de la app.
- **Corregir la frase en inglés cambia la clave.** Cambia también la de `lang/es.json`; si no, el test avisa de la clave sin traducción y de la traducción huérfana.

## Mensajes del dominio

El dominio habla inglés y la interfaz traduce. Un mensaje se escribe una sola vez, como `App\Dockyard\Support\Message`: una plantilla en inglés con marcadores y sus parámetros.

```php
throw new DockyardException('Project [:slug] is not registered.', ['slug' => $slug]);

$this->warnings->add(new Message('Docker did not answer, so Dockyard could not check the name [:name].', ['name' => $name]));
```

```mermaid
flowchart LR
    M["Message<br>plantilla + parámetros"] -->|CLI y logs| E["english()<br>Project [shop] is not registered."]
    M -->|interfaz| L["localized()<br>El proyecto [shop] no está registrado."]
```

- `getMessage()` de una `DockyardException` es el inglés; `localized()`, el texto en el idioma de la interfaz. `attempt()`, los errores de los formularios y los avisos usan `localized()`.
- Un parámetro puede ser otro `Message` (la causa de un aviso) o una lista de ellos (los errores de un compose, uno por línea), y se traduce en el mismo idioma.
- La salida de un comando que falla (`DockyardException::commandFailed()`) va aparte y no se traduce. La interfaz cuenta el fallo con `notice()`: el resumen sin esa salida, que queda en el registro, y qué hacer si Dockyard reconoce la causa (`KnownCause`, por ejemplo sin conexión a internet).
- El resultado de una [operación](../glosario.md#operacion) se guarda como plantilla, así que se lee en el idioma que tenga la interfaz al mostrarlo, aunque haya cambiado después.
- Un texto que no es de Dockyard (el de una excepción inesperada, el de un parser) va como `Message::raw()` y no se traduce.
- Las etiquetas de operación (`OperationLabel`) y los textos del catálogo de complementos (`AddonType`) son frases en inglés que la interfaz pasa por `__()`.

La plantilla tiene que ser un literal en la llamada (`new Message('…')`, `new DockyardException('…')`), no una variable ni una constante: así el test la encuentra. Si el texto depende de un valor, se elige con un `match` que devuelve un `Message` en cada rama (como `AddonRules::credentialHint()`).

## Las páginas de error del router

Caddy sirve `resources/router/errors/*.html` por su cuenta. Cada texto va entre `[[…]]`, en inglés y con marcadores (`:project`, `:host`, `:status`…), y `Router::errorPage()` los escribe traducidos al instalar las páginas en `~/.dockyard/router/errors`, en el idioma de la interfaz. Las variables de Caddy entran como sus expresiones (`{{$project}}`), así que la traducción puede ponerlas donde quiera. Un texto entre `[[…]]` puede llevar marcado (`<strong>`, `<code>`), y su traducción tiene que llevar el mismo.

Cambiar el idioma en Ajustes no reescribe las páginas: cambian la próxima vez que se escribe el router, al iniciarlo o con `dockyard router sync`.

## Añadir un idioma

1. Añade el caso a `App\Dockyard\Locale` (`case French = 'fr';`) y a `languages()`.
2. Crea `lang/fr.json` con las mismas claves que `lang/es.json` y `lang/fr/validation.php` como [`lang/es/validation.php`](../../lang/es/validation.php), con los mensajes de las reglas y los nombres de los campos.
3. Añade la opción al selector de Ajustes → Idioma, con el nombre del idioma en sí mismo («Français») y su `lang` ([contenido.md](../diseno/contenido.md#números-unidades-y-fechas)).
4. Extiende `TranslationsTest` para que compruebe también el archivo nuevo y renderice las pantallas en el idioma nuevo.
