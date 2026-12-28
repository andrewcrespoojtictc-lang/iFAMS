-- Add per-module access and role assignments to the shared user accounts.
-- Existing users retain their Bank Advice role; nobody receives Book Keeping access.
BEGIN;

CREATE TABLE public.user_module_access (
    user_id integer NOT NULL,
    module_code character varying(20) NOT NULL,
    module_role character varying(20) NOT NULL,
    created_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    CONSTRAINT user_module_access_pkey PRIMARY KEY (user_id, module_code),
    CONSTRAINT user_module_access_user_fkey FOREIGN KEY (user_id)
        REFERENCES public."user" (user_id) ON DELETE CASCADE,
    CONSTRAINT user_module_access_module_check CHECK (module_code IN ('bank-advice', 'book-keeping')),
    CONSTRAINT user_module_access_role_check CHECK (
        (module_code = 'bank-advice' AND module_role IN ('drafter', 'reviewer', 'approver', 'admin', 'administrator'))
        OR (module_code = 'book-keeping' AND module_role = 'drafter')
    )
);

INSERT INTO public.user_module_access (user_id, module_code, module_role)
SELECT user_id, 'bank-advice', lower(trim(user_role))
FROM public."user"
WHERE lower(trim(COALESCE(user_role, ''))) IN ('drafter', 'reviewer', 'approver', 'admin', 'administrator')
ON CONFLICT (user_id, module_code) DO NOTHING;

COMMIT;
