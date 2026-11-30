# Project memory

## Product intent & audience

- **Indé'Form suite** — a multi-app platform for training/education management (French context: training organisms, training groups, form modules).
- Three apps: `compte` (account/auth), `form-pilot`, `form-studio`, plus a shared UI kit.
- Currently in beta phase.
- Five suite modules: Form'Pilot, Form'Studio, Stats, Quali, Connect.

## Brand personality & voice

- Product names use apostrophe convention: `Form'Pilot`, `Form'Studio`, `Indé'Form`.
- Module naming is consistent across catalogue and access-rights tables.

## Visual design & UX direction

- Not yet inferred from available context (database-focused turn).

## Decisions, constraints & rationale

- **Stack:** Laravel 12 monorepo; SQLite as default driver in config, Supabase/Postgres as the actual central database.
- **Database:** Supabase Postgres with UUID primary keys. 11 tables created: users, workspaces, memberships, modules (catalogue), workspace_modules (entitlements), plans, subscriptions, organisms, groups, sync_journal, audit_log.
- **Security posture:** RLS enabled on every table with no public policies. All access is server-side only via Laravel's private DB connection; per-workspace isolation enforced in app code and tests.
- **Referential data:** Organisms and groups are archived (not hard-deleted); a group always belongs to one organism.
- **Subscriptions:** Provider-neutral schema (plans + subscriptions) placeholders, ready for Stripe in phase 3.
- **OAuth tables intentionally omitted** — Laravel Passport manages its own tables when the Compte app runs; creating them in Supabase would risk schema drift.
- **Soft delete pattern** used on users table.
- **Users have public UUIDs** (separate from internal IDs) and account types.

## Open questions & assumptions

- Laravel apps still point at SQLite by default; switching config to Postgres offered but not yet done.
- Membership table exists but team features are deferred (future).
- Stripe integration deferred to phase 3.
- A project spec document exists as the source of truth for the shared data model; its full contents not yet captured here.
- UI/UX direction not yet established in project context.