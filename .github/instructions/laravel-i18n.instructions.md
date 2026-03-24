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
- Para traducciones de dominio, usar el prefijo: `$t('materials.add')`.
- No incluir textos literales en componentes, placeholders, botones, etiquetas, estados vacios o mensajes de feedback.

## Ubicacion de claves de traduccion

- **Traducciones por Dominio (MANDATORIO)**: Si el texto pertenece a una entidad, modelo o controlador específico (ej: `Provider`, `Material`, `User`), **DEBE** ir en su archivo de traducción individual dentro de las carpetas de idioma.
  - **Uso de Etiquetas**: Las claves en estos archivos deben ser etiquetas semánticas (ej: `'add'`, `'edit'`, `'delete'`) en lugar de frases completas.
  - **Orden Alfabético**: Al añadir o editar estos archivos, las claves **DEBEN** mantenerse siempre en estricto orden alfabético.
  - Ejemplos existentes: [lang/es/materials.php](lang/es/materials.php), [lang/es/providers.php](lang/es/providers.php), [lang/en/materials.php](lang/en/materials.php), etc.
  - Al crear nuevas entidades en el futuro, se debe crear el archivo correspondiente en cada idioma soportado.
- **Traducciones Genéricas**: Si el texto se reutiliza en muchos sitios y no pertenece claramente a un único dominio, usar los archivos JSON raíz del proyecto (`lang/es.json` y `lang/en.json`).
- Mantener la misma clave y semantica entre idiomas para evitar divergencias.

## Resultado esperado en cada cambio

- Cada texto nuevo queda referenciado mediante clave de traduccion.
- Las claves nuevas quedan registradas en los archivos de idioma correspondientes.
- El backend y el frontend siguen una estrategia de i18n consistente con la estructura existente del proyecto.
