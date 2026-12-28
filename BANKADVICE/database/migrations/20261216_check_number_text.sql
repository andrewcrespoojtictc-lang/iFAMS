BEGIN;

ALTER TABLE public.ada_bankadvice
    ALTER COLUMN check_number TYPE text
    USING check_number::text;

ALTER TABLE public.ada_bankadvicehistory
    ALTER COLUMN check_number TYPE text
    USING check_number::text;

COMMIT;