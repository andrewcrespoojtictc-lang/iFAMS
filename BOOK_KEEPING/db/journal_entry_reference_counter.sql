-- Run once on databases that already have the BOOK_KEEPING schema.
-- Existing yearly JEV numbers are used to seed each counter on first save.
CREATE TABLE IF NOT EXISTS public.bk_journal_entry_ref_counters (
    year integer PRIMARY KEY,
    last_number integer NOT NULL DEFAULT 0 CHECK (last_number >= 0)
);

-- The journal entry schema already defines bk_uq_reference_no; this unique
-- constraint is retained as the final guard against duplicate assignments.

ALTER TABLE public.bk_journal_entries
    ADD COLUMN IF NOT EXISTS source_advice_id integer,
    ADD COLUMN IF NOT EXISTS check_no character varying(30);

-- One bank advice can be attached to at most one journal entry. NULL allows
-- journal entries created without a bank advice lookup.
CREATE UNIQUE INDEX IF NOT EXISTS bk_journal_entries_source_advice_uq
    ON public.bk_journal_entries (source_advice_id)
    WHERE source_advice_id IS NOT NULL;

-- Journal entries created by this form are submitted for review.
ALTER TABLE public.bk_journal_entries
    DROP CONSTRAINT IF EXISTS bk_journal_entries_status_check;
ALTER TABLE public.bk_journal_entries
    DROP CONSTRAINT IF EXISTS bk_chk_je_status;
ALTER TABLE public.bk_journal_entries
    ADD CONSTRAINT bk_chk_je_status
    CHECK (status IN ('Posted', 'For Review', 'Void'));
