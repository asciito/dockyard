import js from '@eslint/js';
import globals from 'globals';

export default [
    {
        ignores: ['public/**', 'vendor/**', 'node_modules/**', 'nativephp/**', 'storage/**', 'bootstrap/cache/**'],
    },
    js.configs.recommended,
    {
        files: ['resources/js/**/*.js'],
        languageOptions: {
            globals: globals.browser,
        },
    },
    {
        files: ['resources/router/**/*.mjs', '*.config.js'],
        languageOptions: {
            globals: globals.node,
        },
    },
];
