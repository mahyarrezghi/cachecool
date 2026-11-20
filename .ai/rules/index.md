# Project rules

Read every rule file whose paths cover the file you are about to change.

| Paths | Rule file |
| --- | --- |
| `templates/**/*.html`, `templates/**/*.css`, `templates/**/*.js` | `web-interface-guidelines.md` |
| `tests/Feature/TemplateIntegrityTest.php` | `web-interface-guidelines.md` |
| `docs/template-build-playbook.md` | `web-interface-guidelines.md` |

The guideline rules apply to every template page under `templates/`. They do not
apply to the application UI under `resources/views/` until that surface has its
own audit.
