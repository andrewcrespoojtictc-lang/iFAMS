-- Roll back module access while preserving Bank Advice roles in the legacy column.
-- Book Keeping-only users are set to NULL so rollback never grants Bank Advice access.
BEGIN;

UPDATE public."user" AS u
SET user_role = access.module_role
FROM public.user_module_access AS access
WHERE access.user_id = u.user_id
  AND access.module_code = 'bank-advice';

UPDATE public."user" AS u
SET user_role = NULL
WHERE EXISTS (
    SELECT 1 FROM public.user_module_access AS access
    WHERE access.user_id = u.user_id AND access.module_code = 'book-keeping'
)
AND NOT EXISTS (
    SELECT 1 FROM public.user_module_access AS access
    WHERE access.user_id = u.user_id AND access.module_code = 'bank-advice'
);

DROP TABLE public.user_module_access;

COMMIT;
