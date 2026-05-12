#!/usr/bin/env python3
"""Generate openapi.public.json (for docs.readiespay.com) and openapi.full.json
(for the admin-embedded docs) from the canonical docs/openapi.yaml.

The public variant strips every operation tagged with an "Admin - *" tag, then
garbage-collects any component schema or response no longer referenced from
what remains. Run from the repo root:

    python3 docs-site/build.py
"""

from __future__ import annotations

import json
import re
import sys
from pathlib import Path

try:
    import yaml
except ImportError:
    sys.exit("PyYAML is required: pip install pyyaml")

ROOT = Path(__file__).resolve().parent.parent
SOURCE = ROOT / "docs" / "openapi.yaml"
PUBLIC = ROOT / "docs-site" / "openapi.public.json"
FULL = ROOT / "docs-site" / "openapi.full.json"

REF_RE = re.compile(r"#/components/(\w+)/([^\"'\s}]+)")


def collect_refs(node, found):
    if isinstance(node, dict):
        for k, v in node.items():
            if k == "$ref" and isinstance(v, str):
                m = REF_RE.match(v)
                if m:
                    found.add((m.group(1), m.group(2)))
            else:
                collect_refs(v, found)
    elif isinstance(node, list):
        for item in node:
            collect_refs(item, found)


def filter_public(spec):
    """Return a copy of spec with Admin - * tagged paths removed, plus any now-orphaned components."""
    out = json.loads(json.dumps(spec))

    # Drop Admin - * entries from the top-level tags array.
    out["tags"] = [t for t in out.get("tags", []) if not t.get("name", "").startswith("Admin - ")]

    # Strip Admin - * entries from x-tagGroups, then drop any group left empty.
    if "x-tagGroups" in out:
        groups = []
        for grp in out["x-tagGroups"] or []:
            kept_tags = [t for t in grp.get("tags", []) if not str(t).startswith("Admin - ")]
            if kept_tags:
                grp = {**grp, "tags": kept_tags}
                groups.append(grp)
        out["x-tagGroups"] = groups

    # Drop operations tagged Admin - *. If a path has no operations left, drop the path too.
    kept_paths = {}
    for path, methods in out.get("paths", {}).items():
        kept_methods = {}
        for method, op in methods.items():
            if not isinstance(op, dict):
                kept_methods[method] = op
                continue
            tags = op.get("tags", []) or []
            if any(t.startswith("Admin - ") for t in tags):
                continue
            kept_methods[method] = op
        if any(isinstance(v, dict) for v in kept_methods.values()):
            kept_paths[path] = kept_methods
    out["paths"] = kept_paths

    # Walk the survivors and collect every $ref still reachable.
    reachable = set()
    # Include the top-level `security` requirements as seed refs (they point at securitySchemes).
    for sec in out.get("security", []) or []:
        for name in sec.keys():
            reachable.add(("securitySchemes", name))
    collect_refs(out["paths"], reachable)
    # tags section + info carries no $refs but harmless to walk anyway
    collect_refs(out.get("webhooks", {}), reachable)

    # Transitive closure: components can reference other components.
    components = out.get("components", {}) or {}
    while True:
        before = len(reachable)
        for section, name in list(reachable):
            node = components.get(section, {}).get(name)
            if node is not None:
                collect_refs(node, reachable)
        if len(reachable) == before:
            break

    # Garbage-collect unreferenced components.
    gc_sections = ("schemas", "responses", "parameters", "securitySchemes", "requestBodies", "headers", "examples")
    for section in gc_sections:
        if section not in components:
            continue
        kept = {}
        for name, node in components[section].items():
            if (section, name) in reachable:
                kept[name] = node
        components[section] = kept

    # Drop empty component sections.
    out["components"] = {k: v for k, v in components.items() if v}

    return out


def main():
    if not SOURCE.is_file():
        sys.exit(f"Source spec not found: {SOURCE}")

    with SOURCE.open() as f:
        spec = yaml.safe_load(f)

    FULL.parent.mkdir(parents=True, exist_ok=True)
    with FULL.open("w") as f:
        json.dump(spec, f, indent=2)

    public = filter_public(spec)
    with PUBLIC.open("w") as f:
        json.dump(public, f, indent=2)

    full_paths = len(spec.get("paths", {}))
    pub_paths = len(public.get("paths", {}))
    full_schemas = len(spec.get("components", {}).get("schemas", {}))
    pub_schemas = len(public.get("components", {}).get("schemas", {}))

    print(f"Wrote {FULL.relative_to(ROOT)}: {full_paths} paths, {full_schemas} schemas")
    print(f"Wrote {PUBLIC.relative_to(ROOT)}: {pub_paths} paths, {pub_schemas} schemas")
    print(f"Stripped {full_paths - pub_paths} admin paths and {full_schemas - pub_schemas} admin-only schemas")


if __name__ == "__main__":
    main()
