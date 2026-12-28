BEGIN;

ALTER TABLE public.ada_bankadvice
    ADD CONSTRAINT ada_bankadvice_bank_fk
        FOREIGN KEY (bank_id) REFERENCES public.ada_bank (bank_id),
    ADD CONSTRAINT ada_bankadvice_fund_fk
        FOREIGN KEY (fund_id) REFERENCES public.ada_fund (fund_id),
    ADD CONSTRAINT ada_bankadvice_account_fk
        FOREIGN KEY (bank_account_id) REFERENCES public.ada_bankaccountnumber (bankaccountnumber_id),
    ADD CONSTRAINT ada_bankadvice_payee_fk
        FOREIGN KEY (payee_id) REFERENCES public.ada_payeeindividualinfo (payee_id),
    ADD CONSTRAINT ada_bankadvice_user_fk
        FOREIGN KEY (user_id) REFERENCES public."user" (user_id);

CREATE INDEX ada_bankadvice_bank_id_idx ON public.ada_bankadvice (bank_id);
CREATE INDEX ada_bankadvice_fund_id_idx ON public.ada_bankadvice (fund_id);
CREATE INDEX ada_bankadvice_bank_account_id_idx ON public.ada_bankadvice (bank_account_id);
CREATE INDEX ada_bankadvice_payee_id_idx ON public.ada_bankadvice (payee_id);
CREATE INDEX ada_bankadvice_user_id_idx ON public.ada_bankadvice (user_id);

COMMIT;
