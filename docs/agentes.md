# Subagentes y reparto del trabajo

Los subagentes no sustituyen al programador: se quedan con lo repetitivo y lo
verificable. La decisión, la revisión y el merge siguen siendo humanos.

## Agentes disponibles

| Agente | Proceso | ¿Edita? | Salida |
|---|---|---|---|
| `backend` | API PHP, servicios, repositorios, tests | Sí, en su rama | Diff, comandos, evidencia, riesgos |
| `db` | Esquema y migraciones idempotentes | Sí, en su rama | Migración probada en copia y conteos |
| `qa` | Revisión, pruebas, seguridad | No | Hallazgos por severidad con archivo:línea |
| `explore` | Búsqueda en el grafo y el código | No | Rutas, nodos y archivos relevantes |

`frontend` no está definido: la regla del trimestre es no tocar la interfaz hasta
marzo. Cuando llegue, se añade con el mismo contrato.

## Tres modos por tarea

Antes de empezar, el agente principal etiqueta la tarea con uno de estos modos.
La etiqueta decide quién hace qué, no el tipo de agente.

### `auto`

Riesgo bajo, alcance claro, reversible y con pruebas que lo demuestren.

- El subagente implementa, prueba y commitea en su rama.
- `qa` revisa el diff.
- Tú miras el resultado al final; si algo no te gusta, se corrige.

Ejemplos: corregir una validación, añadir un test, ordenar una consulta, ajustar
un mensaje de error.

### `asistido`

Hay una parte que requiere criterio, credenciales o una decisión de negocio.

- El subagente prepara el cambio y deja explícito qué parte no puede cerrar.
- Tú aplicas o completas esa parte.
- El subagente verifica después y `qa` revisa el conjunto.

Ejemplos: migración con datos existentes, cambio de una regla de cobro, permiso
nuevo, cualquier cosa que toque la base de operación.

### `humano`

Tú implementas. El agente principal **no toca el código**: escribe la tarjeta de
tarea, espera tu cambio y lo revisa.

- Sirve para aprender una parte del sistema, para trabajo fino de UI o para
  decisiones que no se pueden delegar.
- La tarjeta incluye archivos, criterios y comandos, para que no tengas que
  adivinar el contexto.

## Tarjeta de tarea

Toda tarea empieza con este bloque. Si falta un campo, no se empieza.

```
Modo: auto | asistido | humano
Objetivo: <una frase de negocio>
Criterios de aceptación:
- [ ] <comprobación verificable>
- [ ] <comprobación verificable>
Alcance: <rutas o módulos>
Fuera de alcance: <lo que no se toca>
Evidencia esperada: <test, diff, captura, documento regenerado>
Rama: feat/... | fix/... | chore/...
```

## Contrato de entrega

Un subagente no termina con "listo". Termina con:

```
Rama: <nombre>
Commit: <hash y mensaje>
Archivos: <lista>
Comandos: <qué ejecutó y resultado>
Evidencia: <prueba, salida, comprobación>
Riesgos: <qué puede romper>
Siguiente paso: <qué falta y quién>
```

Si falta la evidencia, la tarea vuelve al subagente. No se acepta un "debería
funcionar".

## Reparto con el humano

| Actividad | Quién |
|---|---|
| Decidir reglas de negocio y prioridades | Humano |
| Consultar el grafo y localizar el código | Subagente |
| Implementar cambios delegables | Subagente |
| Implementar la parte sensible o didáctica | Humano (modo `humano` o `asistido`) |
| Revisar el diff y probar la app | Humano + `qa` |
| Abrir el PR y hacer el merge | Humano |
| Ejecutar Word, Docker o tocar datos reales | Humano |
| Preparar el cuerpo del PR y el release | Agente principal / `release` (cuando exista) |

Reglas duras:

- Ningún agente hace merge ni toca datos reales.
- Nadie lee `.env`, credenciales ni `docs/privado/`.
- Los cambios de dinero, roles, estados o permisos requieren revisión humana.
- Un PR = un entregable con evidencia.

## Permisos

- `backend` y `db`: editan, commitean en su rama, no hacen `git push`, no borran
  volúmenes ni fuerzan resets.
- `qa`: solo lectura; puede ejecutar `git diff`, `php -l` y PHPUnit.
- Todos: comandos peligrosos piden confirmación o se deniegan.

Los permisos se declaran en el frontmatter de cada archivo de
`.opencode/agents/`. El último recurso que coincide gana, así que las reglas
generales van primero y las excepciones después.

## Usarlos en otro proyecto

Los agentes son genéricos: las reglas concretas salen del `AGENTS.md` del
proyecto donde se ejecuten. Para tenerlos disponibles en cualquier repositorio:

```powershell
Copy-Item .opencode\agents\*.md "$env:USERPROFILE\.config\opencode\agents\" -Force
```

El repositorio guarda la copia canónica; la global es una instalación. Si
cambias un agente, actualiza las dos o vuelve a copiar.

## Skills

Además de los agentes, el proyecto trae seis skills en `.opencode/skills/`,
copiadas de [Ponytail](https://github.com/DietrichGebert/ponytail) (MIT, commit
`ebd8654`). No son dependencias: son archivos Markdown que el agente carga
cuando la tarea encaja.

| Skill | Cuándo se usa |
|---|---|
| `ponytail` | Cualquier tarea de código; elige el cambio más pequeño que resuelve el problema. Niveles `lite`, `full` y `ultra`. |
| `ponytail-review` | Segunda mirada a un cambio: corrección, seguridad, carga, tests y qué sobra. |
| `ponytail-audit` | La misma revisión sobre todo el repositorio, por prioridad. |
| `ponytail-debt` | Recoge los comentarios `shortcut:` que se dejaron pendientes. |
| `ponytail-gain` | Muestra el impacto medido del benchmark. |
| `ponytail-help` | Referencia de niveles y comandos. |

Precedencia: las reglas de `AGENTS.md` y el contrato de `qa` mandan sobre
Ponytail. Ponytail reduce código nuevo; no autoriza a saltarse el grafo primero,
el dinero en centavos, los enums cerrados ni los permisos en el servidor.

Instalación global, para otros proyectos:

```powershell
Copy-Item .opencode\skills\* "$env:USERPROFILE\.config\opencode\skills\" -Recurse -Force
```

Origen, licencia y actualización: `.opencode/skills/UPSTREAM.md`.

## Qué no delegar

- Decisiones de negocio, precios, contratos y tratamiento de datos.
- Lectura de secretos o configuración local.
- Merge, publicación de releases y apertura de PR.
- Operaciones sobre la base de operación o datos de clientes.
- Rediseño de interfaz antes de marzo.
