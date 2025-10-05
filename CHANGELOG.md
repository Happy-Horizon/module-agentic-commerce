# Changelog

All notable changes to MaxMage_AgenticCommerce will be documented in this file.

## [0.1.0-dev] - 2025-10-05
### Added
- Initial experimental release (WIP)
- Custom router with exact ACP paths
- Header validation (Authorization, Idempotency-Key, Request-Id, Signature, Timestamp, API-Version)
- Idempotency replay storage (mm_agentic_idempotency)
- Session storage (mm_agentic_session)
- Create/Update/Get/Complete/Cancel controllers (skeletons)
- Spec-shaped payload builder (line items, fulfillment options, totals, order)
