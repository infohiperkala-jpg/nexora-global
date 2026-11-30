# Account and Database Foundation

## Included in this stage

- Laravel migrations for users, roles, user-role assignments, vendor profiles, and stores.
- Initial roles: `buyer`, `vendor`, and `super-admin`.
- User and role Eloquent models with role relationships.
- Session-based registration, login, logout, and current-user routes.
- Public registration assigns only the buyer role. It cannot grant vendor or administrator privileges.
- Login is rate-limited and rotates the session identifier.
- Passwords are stored through Laravel's hashed password cast and require a minimum length and mixed character classes.

## Routes

| Method | Path | Access |
|---|---|---|
| POST | `/register` | Guest |
| POST | `/login` | Guest, rate-limited |
| POST | `/logout` | Authenticated |
| GET | `/me` | Authenticated |

These endpoints return JSON. Since they use Laravel's web/session middleware, browser clients must retain the session cookie and send a valid CSRF token for state-changing requests.

## Important production work still required

- Email verification workflow and verified-email enforcement for sensitive actions.
- Password reset and account recovery.
- Multi-factor authentication for administrators.
- Admin-controlled vendor onboarding and approval workflow.
- Authorization policies and permission matrix; role labels alone are not authorization.
- Automated feature tests, migration tests, and security review.
- Localization, privacy/consent records, audit logs, and account lifecycle handling.

## Applying migrations

Back up the database first. Configure the database in `.env`, then run:

```bash
php artisan migrate
```

Do not import the earlier standalone SQL baseline into the same database before running these Laravel migrations; the two schemas are separate starting artifacts and may overlap in table names.
