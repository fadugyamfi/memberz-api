# CLAUDE.md

Guidance for Claude Code when working in this repository.

The architecture notes, commands, conventions and gotchas live in a single
shared file so they stay in sync for every agent and for humans:

@AGENTS.md

## Working notes

- Prefer opening `vendor/fadugyamfi/laravel-api-base/src/` directly over
  guessing what a base trait method does — it's small and authoritative.
- When adding a new resource, search for the closest existing analogue first
  (e.g. `OrganisationMemberCategory` for a simple tenant-scoped CRUD resource,
  `Tag`/`TagController` for anything polymorphic/taggable) and copy its shape
  rather than inventing a new one.
- Multi-tenancy requires an `X-Tenant-Id` header; you cannot exercise most
  endpoints without a valid organisation UUID and an authenticated user tied
  to it.
