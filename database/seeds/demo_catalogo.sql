-- ============================================================
-- Datos de ejemplo — catálogo de referencia
-- ============================================================
-- NO se cargan automáticamente: `database/migrations/` es solo esquema.
-- Estos son los productos del primer negocio que usó el sistema
-- (distribuidor de pescado, queso y carne) y sirven para probar la
-- aplicación con datos realistas.
--
-- Uso:
--   docker compose cp database/seeds/demo_catalogo.sql db:/tmp/demo.sql
--   docker compose exec -T db sh -c \
--     'mysql -u root -p"$MYSQL_ROOT_PASSWORD" "$MYSQL_DATABASE" < /tmp/demo.sql'
--   docker compose exec -T db rm -f /tmp/demo.sql
--
-- Para un catálogo distinto (ferretería, despensa, farmacia…), reemplaza
-- estas filas: el esquema no depende de los nombres ni de las categorías.

-- Solo se carga en una base con el catálogo vacío. Si ya hay categorías o
-- productos, no inserta nada: evita mezclar el ejemplo con datos de un cliente.
SET @demo_permitido = ((SELECT COUNT(*) FROM categorias) + (SELECT COUNT(*) FROM productos)) = 0;

INSERT INTO categorias (nombre, descripcion)
SELECT d.nombre, d.descripcion
FROM (
  SELECT 'Pescado' AS nombre, 'Pescado fresco vendido por canastas o kilos' AS descripcion
  UNION ALL SELECT 'Queso', 'Queso blanco vendido por kilo'
  UNION ALL SELECT 'Carne Serrana', 'Carne de res serrana vendida por kilo'
) AS d
WHERE @demo_permitido = 1;

-- Precios de demostración: no corresponden a ningún negocio real.
INSERT INTO productos (categoria_id, nombre, unidad_medida, precio_compra, precio_venta, kilos_por_canasta)
SELECT c.id, d.nombre, d.unidad_medida, d.precio_compra, d.precio_venta, d.kilos_por_canasta
FROM (
  SELECT 'Pescado' AS categoria, 'Pescado (media canasta)' AS nombre,
         'canasta' AS unidad_medida, 120000 AS precio_compra, 15000 AS precio_venta,
         20 AS kilos_por_canasta
  UNION ALL SELECT 'Queso', 'Queso', 'kilo', 4000, 8000, NULL
  UNION ALL SELECT 'Carne Serrana', 'Carne Serrana', 'kilo', 15000, 25000, NULL
) AS d
JOIN categorias c ON c.nombre = d.categoria
WHERE @demo_permitido = 1;
