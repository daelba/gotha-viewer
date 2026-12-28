# Changelog 2026-12

## 2026-12-28 (Překrývání spojů v rodokmenu)

### Fixed
- `src/TreeBuilder.php` řadí děti a svazky chronologicky a odděluje spoje opakovaných manželství; regresní scénáře pokrývá `tests/smoke/tree_q15.php`. [Ověření a produkční nasazení](https://github.com/daelba/gotha-viewer/issues/3#issuecomment-8153800039).

### Changed
- `.clinerules/instructions.md` používá pro produkční Docker nasazení `make up` podle `docs/deployment.md`.
