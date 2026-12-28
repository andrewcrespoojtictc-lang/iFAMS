# BANKADVICE

## Database setup

The application needs PostgreSQL and the PDO PostgreSQL extension. Configure the connection with `BANKADVICE_DB_HOST`, `BANKADVICE_DB_PORT`, `BANKADVICE_DB_NAME`, `BANKADVICE_DB_USER`, and `BANKADVICE_DB_PASSWORD` environment variables. For local development, the app can read the ignored project `.env` file. Keep that file private and outside source control.

Before enabling logins on a new database, run the SQL files in `database/migrations/` with a database administrator. The web application role needs only `CONNECT` on the database, `USAGE` on the `public` schema, `SELECT`, `INSERT`, `UPDATE`, and `DELETE` on app tables, `USAGE` and `SELECT` on sequences, and `EXECUTE` on app functions. Do not run the web app as a PostgreSQL superuser.
