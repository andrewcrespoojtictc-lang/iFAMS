# FAMS

Apache document root project containing the Bank Advice and Book Keeping applications.

- `BANKADVICE/` contains Bank Advice workflows and their database migrations.
- `BOOK_KEEPING/` contains Book Keeping workflows and its database schema.
- `shared/` contains the shared authentication, user and role code, database environment loader, PHP includes, and layout templates.
- `assets/` contains common assets. Book Keepingâ€™s distinct asset versions are under `assets/book_keeping/`.

Open `/FAMS/` through the local web server. Each application reads its database settings from its local `.env` file.