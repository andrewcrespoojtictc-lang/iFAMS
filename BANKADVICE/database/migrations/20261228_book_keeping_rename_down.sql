-- Reverse the Book Keeping names while preserving all schema and access data.
BEGIN;

ALTER TABLE public.user_module_access
    DROP CONSTRAINT user_module_access_module_check,
    DROP CONSTRAINT user_module_access_role_check;

UPDATE public.user_module_access
SET module_code = 'fams'
WHERE module_code = 'book-keeping';

ALTER TABLE public.user_module_access
    ADD CONSTRAINT user_module_access_module_check
        CHECK (module_code IN ('bank-advice', 'fams')),
    ADD CONSTRAINT user_module_access_role_check
        CHECK (
            (module_code = 'bank-advice' AND module_role IN ('drafter', 'reviewer', 'approver', 'admin', 'administrator'))
            OR (module_code = 'fams' AND module_role = 'drafter')
        );

DO $rename_routines$
DECLARE
    item record;
BEGIN
    FOR item IN
        SELECT n.nspname, p.proname, pg_get_function_identity_arguments(p.oid) AS args,
               p.prokind
        FROM pg_proc p
        JOIN pg_namespace n ON n.oid = p.pronamespace
        WHERE n.nspname = 'public' AND p.proname LIKE 'bk\_%' ESCAPE '\'
    LOOP
        EXECUTE format('ALTER %s %I.%I(%s) RENAME TO %I',
            CASE WHEN item.prokind = 'p' THEN 'PROCEDURE' ELSE 'FUNCTION' END,
            item.nspname, item.proname, item.args,
            'fams_' || substring(item.proname FROM 4));
    END LOOP;
END
$rename_routines$;

DO $rename_triggers$
DECLARE
    item record;
BEGIN
    FOR item IN
        SELECT n.nspname, t.relname, tr.tgname
        FROM pg_trigger tr
        JOIN pg_class t ON t.oid = tr.tgrelid
        JOIN pg_namespace n ON n.oid = t.relnamespace
        WHERE n.nspname = 'public' AND NOT tr.tgisinternal
          AND tr.tgname LIKE 'bk\_%' ESCAPE '\'
    LOOP
        EXECUTE format('ALTER TRIGGER %I ON %I.%I RENAME TO %I',
            item.tgname, item.nspname, item.relname,
            'fams_' || substring(item.tgname FROM 4));
    END LOOP;
END
$rename_triggers$;

DO $rename_constraints$
DECLARE
    item record;
BEGIN
    FOR item IN
        SELECT n.nspname, t.relname, con.conname
        FROM pg_constraint con
        JOIN pg_class t ON t.oid = con.conrelid
        JOIN pg_namespace n ON n.oid = t.relnamespace
        WHERE n.nspname = 'public' AND con.conname LIKE 'bk\_%' ESCAPE '\'
    LOOP
        EXECUTE format('ALTER TABLE %I.%I RENAME CONSTRAINT %I TO %I',
            item.nspname, item.relname, item.conname,
            'fams_' || substring(item.conname FROM 4));
    END LOOP;
END
$rename_constraints$;

DO $rename_relations$
DECLARE
    item record;
    renamed text;
BEGIN
    FOR item IN
        SELECT n.nspname, c.relname,
               CASE
                   WHEN c.relkind = 'S' THEN 'SEQUENCE'
                   WHEN c.relkind IN ('i', 'I') THEN 'INDEX'
                   WHEN c.relkind = 'v' THEN 'VIEW'
                   WHEN c.relkind = 'm' THEN 'MATERIALIZED VIEW'
                   WHEN c.relkind = 'f' THEN 'FOREIGN TABLE'
                   ELSE 'TABLE'
               END AS alter_kind
        FROM pg_class c
        JOIN pg_namespace n ON n.oid = c.relnamespace
        WHERE n.nspname = 'public'
          AND c.relname LIKE 'bk\_%' ESCAPE '\'
          AND c.relkind IN ('r', 'p', 'S', 'i', 'I', 'v', 'm', 'f')
        ORDER BY CASE WHEN c.relkind IN ('r', 'p') THEN 1 ELSE 0 END, c.relname
    LOOP
        renamed := 'fams_' || substring(item.relname FROM 4);
        EXECUTE format('ALTER %s %I.%I RENAME TO %I',
            item.alter_kind, item.nspname, item.relname, renamed);
    END LOOP;
END
$rename_relations$;

COMMIT;
