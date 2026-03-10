---
description: "Use when creating or editing user-facing text in Laravel backend or Vue frontend. Enforce mandatory project i18n with Laravel translation files and translation helpers."
name: "Laravel I18n Mandatory Strings"
applyTo:
  - "app/**/*.php"
  - "resources/**/*.{vue,js,ts,blade.php}"
  - "routes/**/*.php"
---
# Regla obligatoria de traducciones (Laravel i18n)

- Toda frase visible para usuario debe existir en los archivos de traduccion del proyecto.
- Nunca dejar textos literales (hardcoded) en backend ni frontend.
- Antes de crear una clave nueva, reutilizar una clave de traduccion existente si aplica.
- Si se crea una clave nueva, agregarla en los idiomas soportados por el proyecto siguiendo la estructura ya definida.

## Backend (Laravel/PHP)

- Usar funciones de traduccion del framework para cualquier texto visible:
  - `__('clave')`
  - `trans('clave')`
  - `@lang('clave')` (en Blade)
- Aplicar esta regla en controladores, requests, validaciones, servicios, excepciones y vistas.

## Frontend (Vue/JS/TS)

- Usar funciones de traduccion del frontend configuradas en el proyecto (por ejemplo `$t('clave')`).
- No incluir textos literales en componentes, placeholders, botones, etiquetas, estados vacios o mensajes de feedback.

## Ubicacion de claves de traduccion

- Si el texto se reutiliza en varios sitios y no pertenece claramente a un unico modelo o controlador, usar los JSON genericos del proyecto (por ejemplo `lang/es.json` y `lang/en.json`).
- Si el texto pertenece a una sola entidad, modelo o controlador (por ejemplo `providers` o `materials`), usar/crear su archivo de traduccion especifico por dominio siguiendo la estructura existente en `lang/es` y `lang/en`.
- Mantener la misma clave y semantica entre idiomas para evitar divergencias.

## Resultado esperado en cada cambio

- Cada texto nuevo queda referenciado mediante clave de traduccion.
- Las claves nuevas quedan registradas en los archivos de idioma correspondientes.
- El backend y el frontend siguen una estrategia de i18n consistente con la estructura existente del proyecto.
