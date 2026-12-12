# Translations

How to write an interface text so it comes out in Spanish and in English, how a domain message arrives translated and how to add another language. It is for anyone who changes a screen, an error message or a router page.

The interface (window, menu bar panel, notifications, dialogs and [router](../glossary.md#router) error pages) comes out in Spanish or in English: the system's language, or the one chosen in Settings → Language. The CLI, the logs and the exceptions are always in English. How each text is written in both languages (voice, vocabulary, punctuation) is in [design/content.md](../design/content.md).

## How it works

- **The key is the English sentence** and [`lang/es.json`](../../../lang/es.json) has its translation, as is customary in Laravel: that way the exceptions, already in English, serve as keys. There is no `lang/en.json`: a text without a translation comes out as is, in English.
- **The language is decided on every request.** The `ApplyLocale` middleware applies the one given by `App\Desktop\Localization`: the `locale` setting and, with “System”, the system language if it is Spanish or English, or otherwise `APP_LOCALE` (Spanish, the one the `.env` sets by default). The supervisor and the notifications apply it when they are written.
- **The tests in [`tests/Feature/TranslationsTest.php`](../../../tests/Feature/TranslationsTest.php)** look for the keys in the code and fail if one has no translation, if a translation is no longer used by anyone, if a translation loses a placeholder from its key or if a view writes visible text outside `__()`. They also render each screen in both languages and fail if it shows a sentence from the other one.
- **Forms** validate with Laravel's messages in English and with those of [`lang/es/validation.php`](../../../lang/es/validation.php) in Spanish. The field names are in the `attributes` of that file and of [`lang/en/validation.php`](../../../lang/en/validation.php), by the component's property: a new field goes in both, or English would name it by its property (“new port”).

## Adding a text to the interface

1. Write it in English inside `__()`, with the vocabulary from [content.md](../design/content.md#vocabulary):

   ```blade
   <dock:button wire:click="start">{{ __('Start') }}</dock:button>
   <dock:field :label="__('Web service')">…</dock:field>
   ```

   In a Livewire component, the same: `$this->notify(__('Copied .env'))`.

2. Add the pair to `lang/es.json`, in alphabetical order:

   ```json
   "Web service": "Servicio web",
   ```

3. Run `vendor/bin/pest tests/Feature/TranslationsTest.php`.

Rules:

- **Whole sentences, never fragments that get concatenated.** Word order changes between languages. What varies goes in a placeholder: `__('Started :name', ['name' => $project->name])` and `"Started :name": "Se inició :name"`. The translation keeps the same placeholders (the test checks it).
- **Plurals with `trans_choice()`:** `trans_choice('{1} :count project|[2,*] :count projects', $total)` and, in `lang/es.json`, the same structure: `"{1} :count proyecto|[2,*] :count proyectos"`.
- **Sentences with code in them** (a network, a file): `InlineCode::sentence('Deletes the :volume volume and starts again empty.', ['volume' => $volume])`, in the component. It translates the sentence, escapes every value and puts those of the second argument in `<code>`; the view echoes it with `{{ }}`.
- **Not translated:** proper and technical names (Dockyard, Docker, HTTPS, TablePlus…), nor what the user types or copies (paths, commands, service names, the `default` network). A view can write those names without `__()`; the list is in the test (`UNTRANSLATED_WORDS`). A technical name shown as interface text (Compose, Caddy, Vite) does go through `__()`, with an identical entry in `lang/es.json`. A text that goes through `__()` and is the same in both languages (“Bucket”, “SMTP”) also goes in `lang/es.json`, with the same value: that way the test knows it isn't missing.
- **The gallery** (`/gallery`) translates its titles and its explanations, but not its sample data; the views test doesn't look at it (`SAMPLE_VIEWS`).
- **Texts that depend on the system** (“Finder”, “menu bar”, “⌘Q”) go as placeholders (`:file_manager`, `:tray`, `:quit_shortcut`); they are filled in with macOS's, Dockyard's only system.
- **Dates and times** go through `App\View\LocalTime`, which uses the machine's time zone and the language's format; `diffForHumans()` already follows the app's language.
- **Correcting the English sentence changes the key.** Change the one in `lang/es.json` too; otherwise, the test warns about the untranslated key and the orphaned translation.

## Domain messages

The domain speaks English and the interface translates. A message is written only once, as an `App\Dockyard\Support\Message`: an English template with placeholders and its parameters.

```php
throw new DockyardException('Project [:slug] is not registered.', ['slug' => $slug]);

$this->warnings->add(new Message('Docker did not answer, so Dockyard could not check the name [:name].', ['name' => $name]));
```

```mermaid
flowchart LR
    M["Message<br>template + parameters"] -->|CLI and logs| E["english()<br>Project [shop] is not registered."]
    M -->|interface| L["localized()<br>El proyecto [shop] no está registrado."]
```

- `getMessage()` of a `DockyardException` is the English; `localized()`, the text in the interface's language. `attempt()`, form errors and warnings use `localized()`.
- A parameter can be another `Message` (the cause of a warning) or a list of them (the errors of a compose file, one per line), and it is translated into the same language.
- The output of a failing command (`DockyardException::commandFailed()`) goes separately and isn't translated. The interface tells the failure with `notice()`: the summary without that output, which stays in the log, and what to do when Dockyard recognises the cause (`KnownCause`, such as no internet connection).
- The result of an [operation](../glossary.md#operacion) is stored as a template, so it is read in whatever language the interface has when it is shown, even if it changed afterwards.
- A text that isn't Dockyard's (that of an unexpected exception, that of a parser) goes as `Message::raw()` and isn't translated.
- Operation labels (`OperationLabel`) and the texts of the add-on catalog (`AddonType`) are English sentences that the interface passes through `__()`.

The template has to be a literal in the call (`new Message('…')`, `new DockyardException('…')`), not a variable or a constant: that way the test finds it. If the text depends on a value, it is chosen with a `match` that returns a `Message` in each branch (like `AddonRules::credentialHint()`).

## The router's error pages

Caddy serves `resources/router/errors/*.html` on its own. Each text goes between `[[…]]`, in English and with placeholders (`:project`, `:host`, `:status`…), and `Router::errorPage()` writes them translated when it installs the pages in `~/.dockyard/router/errors`, in the interface's language. Caddy's variables go in as their expressions (`{{$project}}`), so the translation can put them wherever it wants. A text between `[[…]]` can carry markup (`<strong>`, `<code>`), and its translation has to carry the same.

Changing the language in Settings doesn't rewrite the pages: they change the next time the router is written, when it starts or with `dockyard router sync`.

## Adding a language

1. Add the case to `App\Dockyard\Locale` (`case French = 'fr';`) and to `languages()`.
2. Create `lang/fr.json` with the same keys as `lang/es.json` and `lang/fr/validation.php` like [`lang/es/validation.php`](../../../lang/es/validation.php), with the rule messages and the field names.
3. Add the option to the Settings → Language selector, with the language's name in itself (“Français”) and its `lang` ([content.md](../design/content.md#numbers-units-and-dates)).
4. Extend `TranslationsTest` so it also checks the new file and renders the screens in the new language.
