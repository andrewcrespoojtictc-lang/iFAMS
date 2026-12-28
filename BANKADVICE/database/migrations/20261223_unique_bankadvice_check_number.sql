BEGIN;

CREATE UNIQUE INDEX IF NOT EXISTS ada_bankadvice_check_number_uq
    ON public.ada_bankadvice (btrim(check_number))
    WHERE check_number IS NOT NULL AND btrim(check_number) <> '';

COMMIT;
