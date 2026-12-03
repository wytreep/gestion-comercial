# Reglas para agentes

## Grafo de conocimiento primero

Este repositorio tiene un grafo en `graphify-out/graph.json` (Graphify). Antes de
explorar el código con `grep`, `glob` o lecturas masivas de archivos:

1. Si existe `graphify-out/graph.json`, empieza por el grafo:
   - `graphify query "<pregunta>"` para contexto amplio o preguntas de arquitectura.
   - `graphify path "A" "B"` para trazar cómo se conectan dos conceptos.
   - `graphify explain "X"` para ver un nodo y sus vecinos.
   - `graphify section "docs/archivo.md#Seccion"` para leer una sección concreta.
2. Usa `grep`/`read` solo cuando:
   - el grafo no tenga el nodo o la relación que buscas,
   - necesites el texto exacto de una línea o un fragmento,
   - el grafo esté desactualizado respecto al cambio que estás investigando.
3. Si cambias código o documentación de forma significativa, actualiza el grafo:
   - `graphify update .`
   - o `/graphify . --update`.
4. No leas `GRAPH_REPORT.md` completo para una pregunta concreta: usa `graphify query`.
   El informe es para revisión de arquitectura, no para buscar un símbolo.
5. `graphify-out/` no se versiona (está en `.gitignore`) y se regenera cuando haga falta.

## Subagentes y modos de trabajo

- `backend`, `db` y `qa` viven en `.opencode/agents/`; `explore` es integrado.
- Toda tarea se etiqueta antes de empezar: `auto`, `asistido` o `humano`.
- En modo `humano`, el agente principal no implementa: escribe la tarjeta de
  tarea y revisa el cambio del programador.
- Un subagente no hace merge, no toca datos reales y no lee `.env`.
- Detalle, tarjeta de tarea y contrato de entrega: `docs/agentes.md`.

## Skills

- `.opencode/skills/` incluye `ponytail` y sus cinco comandos, copiados del
  repositorio oficial (MIT). Ver `.opencode/skills/UPSTREAM.md`.
- `ponytail` reduce el código nuevo; no autoriza a saltarse las reglas de este
  archivo. Ante conflicto, mandan las reglas del proyecto.
- `ponytail-review` y `qa` se solapan: `qa` es el contrato del proyecto y
  devuelve veredicto; `ponytail-review` es una segunda mirada opcional.

## Reglas del proyecto

- Un PR = un entregable con evidencia.
- No usar `git add -A`: añadir rutas explícitas (`.mcp.json` y `.markdown-collab/` quedan fuera).
- Desarrollo en 8081 y operación en 8080; las pruebas nunca tocan datos reales.
- Nada de refactor de frontend ni rediseño de UI hasta marzo.
- Sin Node/NestJS, Kubernetes, Kafka ni microservicios este trimestre.
- Los enums cerrados se respetan; el trinquete de auditoría solo baja.
