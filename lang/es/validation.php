<?php

/*
 * Spanish messages for the validation rules the interface uses.
 * A rule missing here falls back to Laravel's English message: add it when
 * a form starts using it. The field names come from `attributes`.
 */

return [

    'between' => [
        'array' => 'El campo :attribute debe tener entre :min y :max elementos.',
        'file' => 'El campo :attribute debe pesar entre :min y :max kilobytes.',
        'numeric' => 'El campo :attribute debe estar entre :min y :max.',
        'string' => 'El campo :attribute debe tener entre :min y :max caracteres.',
    ],
    'different' => 'El campo :attribute y :other deben ser distintos.',
    'enum' => 'El valor elegido en :attribute no es válido.',
    'integer' => 'El campo :attribute debe ser un número entero.',
    'max' => [
        'array' => 'El campo :attribute no puede tener más de :max elementos.',
        'file' => 'El campo :attribute no puede pesar más de :max kilobytes.',
        'numeric' => 'El campo :attribute no puede ser mayor que :max.',
        'string' => 'El campo :attribute no puede tener más de :max caracteres.',
    ],
    'min' => [
        'array' => 'El campo :attribute debe tener al menos :min elementos.',
        'file' => 'El campo :attribute debe pesar al menos :min kilobytes.',
        'numeric' => 'El campo :attribute debe ser al menos :min.',
        'string' => 'El campo :attribute debe tener al menos :min caracteres.',
    ],
    'required' => 'El campo :attribute es obligatorio.',
    'starts_with' => 'El campo :attribute debe empezar por uno de estos valores: :values.',
    'string' => 'El campo :attribute debe ser un texto.',

    /*
     * The names of the fields, by the property of the component that holds
     * them. A component can still pass its own (Projects\Show does).
     */
    'attributes' => [
        // Addons\Create
        'newName' => 'nombre',
        'newPort' => 'puerto',
        'newType' => 'tipo',
        'newVersion' => 'versión',

        // Addons\Manage\Settings
        'editCredentials.*' => 'credencial',
        'editName' => 'nombre',
        'editPorts.*' => 'puerto',
        'editVersion' => 'versión',

        // Settings\Preferences
        'editor' => 'editor',
        'httpPort' => 'puerto HTTP',
        'httpsPort' => 'puerto HTTPS',
        'thumbnailInterval' => 'intervalo de miniaturas',

        // Projects\Create and Projects\Show\Overview
        'name' => 'nombre',
        'path' => 'carpeta',
        'upstreamPort' => 'puerto',
        'upstreamService' => 'servicio',
    ],

];
