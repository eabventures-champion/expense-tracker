# CediLedger Workspace Rules

## Git Workflow
- Always stage, commit (with a clear descriptive message), and push changes to `origin main` after completing and verifying any feature or bug fix.

## Testing & Database Safety
- `phpunit.xml` runs against the local development database (SQLite in-memory is commented out).
- **Never** use `RefreshDatabase` or `migrate:fresh` in tests or commands against the local database.
- Always use `Illuminate\Foundation\Testing\DatabaseTransactions` in Laravel Feature tests so test data rolls back automatically without affecting existing local accounts or records.

## Mobile-First UI & Tables
- Every tabular view must use `<table class="data-table">` inside `<div class="table-wrap">` so the global responsive mobile card-row rules in `resources/views/layouts/app.blade.php` apply automatically.
- Ensure table rows and grid cards never overflow or drag horizontally on mobile viewports (`<= 720px`, e.g., 375px iPhone SE): avoid fixed `min-width` values or `minmax(340px, 1fr)` (prefer `minmax(min(100%, 320px), 1fr)`).
