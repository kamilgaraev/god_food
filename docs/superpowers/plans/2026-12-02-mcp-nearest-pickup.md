# MCP nearest pickup implementation plan

Goal: Pickup-only MCP with address-based nearest CDEK/Ozon selection.
Architecture: Extend find_pickup_points, add focused PickupSearch orchestration/ranking, retain provider adapters and checkout validation.
Spec: ../specs/2026-12-02-mcp-nearest-pickup-design.md

- [x] Add failing behavior tests: courier rejected, both providers pickup-only; nearest sorting before limit, invalid coordinates, partial provider failure, no precise house, provider filter.
- [x] Add PickupSearch.php and wire address geocoding/provider retrieval through Shop.php; preserve city list mode. Enforce pickup at schema and checkout boundary. Update protocol instructions.
- [x] Run module PHP suites, lint, diff check; verify runtime on DEV, then publish same runtime to PROD and perform read-only MCP checks. Do not create real orders/payments.
- [x] Update README/work log with distinct intervals for courier restriction and nearest search; commit only task changes.
