"""Pull Overture Maps places for the D.I. Khan box into JSON for bin/import_overture.php.

Needs Python 3 and DuckDB (pip install duckdb); not used by the website itself.
Usage: python bin/overture_extract.py RELEASE OUT.json [SOURCE]
  RELEASE  e.g. 2026-11-18.0 (latest: https://stac.overturemaps.org/catalog.json, "latest")
  SOURCE   optional local parquet already cut to the box (skips the slow worldwide scan, ~10+ min)
Bounding box matches OSM_BBOX in config.php: south 31.75, west 70.80, north 31.92, east 71.00.
"""
import json, sys
import duckdb

release, out = sys.argv[1], sys.argv[2]
con = duckdb.connect()
if len(sys.argv) > 3:
    src = f"read_parquet('{sys.argv[3]}')"
else:
    con.sql("INSTALL httpfs; LOAD httpfs; SET s3_region='us-west-2';")
    src = f"read_parquet('s3://overturemaps-us-west-2/release/{release}/theme=places/type=place/*', hive_partitioning=1)"
rows = con.sql(f"""
  SELECT id, names.primary AS name, basic_category, taxonomy.primary AS taxonomy, phones,
         addresses[1].freeform AS address, (bbox.ymin + bbox.ymax) / 2 AS lat, (bbox.xmin + bbox.xmax) / 2 AS lng,
         confidence, websites[1] AS website
  FROM {src}
  WHERE bbox.xmin BETWEEN 70.80 AND 71.00 AND bbox.ymin BETWEEN 31.75 AND 31.92""").fetchall()
cols = ['id', 'name', 'basic_category', 'taxonomy', 'phones', 'address', 'lat', 'lng', 'confidence', 'website']
with open(out, 'w', encoding='utf-8') as f:
    json.dump([dict(zip(cols, r)) for r in rows], f, ensure_ascii=False, indent=0)
print(f"{len(rows)} places -> {out}")
