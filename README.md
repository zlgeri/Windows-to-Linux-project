# Pingvinköltöztető

A Windows-to-Linux migration planner for individuals and small businesses.

## Laravel authentication API

Send JSON with `Accept: application/json`. Registration and login return
a profile in `data` and a Sanctum token in `token`.
Use `Authorization: Bearer <token>` for private routes.

| Method | Path | Input | Success |
| --- | --- | --- | --- |
| POST | /api/auth/register | name, email, password (8+ characters), password_confirmation | 201 |
| POST | /api/auth/login | email, password | 200 |
| GET | /api/auth/me | Bearer token | 200 with profile in data |
| POST | /api/auth/logout | Bearer token | 204, current token revoked |

Invalid credentials return 401. Validation errors return 422.

Run `php artisan test` from the configured backend directory.

## Acknowledgements

We asked AI tools for help writing code, designing tests, and preparing documentation.
