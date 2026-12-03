# Origen de las skills de Ponytail

Copiadas sin modificar desde el repositorio oficial. Licencia MIT, incluida en
`LICENSE-ponytail.txt`.

- Origen: https://github.com/DietrichGebert/ponytail
- Commit: `ebd8654c2c627f721eb8f9c0d1bd4090a29f9e10` (2026-11-22)
- Archivos: `skills/ponytail*/SKILL.md`

## Qué se instaló

| Skill | Para qué |
|---|---|
| `ponytail` | Modo senior vago: el cambio más pequeño que resuelve la tarea, con niveles `lite`, `full` y `ultra`. |
| `ponytail-review` | Revisión de un cambio: corrección, seguridad, carga real, tests y qué sobra. |
| `ponytail-audit` | La misma revisión sobre todo el repositorio, ordenada por prioridad. |
| `ponytail-debt` | Lista los comentarios `shortcut:` que se dejaron para después. |
| `ponytail-gain` | Muestra el impacto medido del benchmark de Ponytail. |
| `ponytail-help` | Tarjeta de referencia de niveles y comandos. |

## Qué no se instaló

- El plugin de npm (`@dietrichgebert/ponytail`) y sus hooks: esta copia funciona
  sin dependencias y sin conexión.
- La banda de coste de Claude Code: es específica de esa herramienta.

## Cómo actualizar

```powershell
$root = ".opencode\skills"
foreach ($n in 'ponytail','ponytail-review','ponytail-audit','ponytail-debt','ponytail-gain','ponytail-help') {
  Invoke-WebRequest "https://raw.githubusercontent.com/DietrichGebert/ponytail/main/skills/$n/SKILL.md" -OutFile "$root\$n\SKILL.md" -UseBasicParsing
}
```

Después, actualiza el commit de este archivo y vuelve a copiar a
`~/.config/opencode/skills/` si quieres que otros proyectos usen la misma
versión.

## Relación con las reglas del proyecto

Ponytail reduce el código nuevo; no autoriza a saltarse las reglas de
`AGENTS.md`. En este proyecto siguen mandando: grafo primero, dinero en
centavos, enums cerrados, permisos en el servidor, entornos separados y nada de
refactor de interfaz antes de marzo.
