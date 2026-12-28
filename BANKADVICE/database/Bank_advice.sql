--
-- PostgreSQL database dump
--

\restrict ooR7gnFyeJ8qaHTFhc0aDMrRN5N1LqXe5aGjyqErwbUcq7wSWxICrpisryhmlZ4

-- Dumped from database version 18.6
-- Dumped by pg_dump version 18.6

-- Started on 2026-12-18 14:29:59

SET statement_timeout = 0;
SET lock_timeout = 0;
SET idle_in_transaction_session_timeout = 0;
SET transaction_timeout = 0;
SET client_encoding = 'UTF8';
SET standard_conforming_strings = on;
SELECT pg_catalog.set_config('search_path', '', false);
SET check_function_bodies = false;
SET xmloption = content;
SET client_min_messages = warning;
SET row_security = off;

--
-- TOC entry 2 (class 3079 OID 51284)
-- Name: pgcrypto; Type: EXTENSION; Schema: -; Owner: -
--

CREATE EXTENSION IF NOT EXISTS pgcrypto WITH SCHEMA public;


--
-- TOC entry 5035 (class 0 OID 0)
-- Dependencies: 2
-- Name: EXTENSION pgcrypto; Type: COMMENT; Schema: -; Owner: 
--

COMMENT ON EXTENSION pgcrypto IS 'cryptographic functions';


--
-- TOC entry 244 (class 1255 OID 16509)
-- Name: generate_advice_no(); Type: FUNCTION; Schema: public; Owner: postgres
--

CREATE FUNCTION public.generate_advice_no() RETURNS character varying
    LANGUAGE plpgsql
    AS $$
DECLARE
    last_no INTEGER;
BEGIN
    SELECT COALESCE(MAX(RIGHT(advice_no, 5)::INTEGER), 0)
    INTO last_no
    FROM ada_bankadvice
    WHERE advice_no LIKE 'BA-' || EXTRACT(YEAR FROM CURRENT_DATE) || '-%';

    RETURN 'BA-' ||
           EXTRACT(YEAR FROM CURRENT_DATE)::TEXT ||
           '-' ||
           LPAD((last_no + 1)::TEXT, 5, '0');
END;
$$;


ALTER FUNCTION public.generate_advice_no() OWNER TO postgres;

--
-- TOC entry 245 (class 1255 OID 16510)
-- Name: generate_bankadvicenumber(); Type: FUNCTION; Schema: public; Owner: postgres
--

CREATE FUNCTION public.generate_bankadvicenumber() RETURNS character varying
    LANGUAGE plpgsql
    AS $$
DECLARE
    current_year TEXT;
    last_number INTEGER;
    new_number VARCHAR;
BEGIN
    current_year := TO_CHAR(CURRENT_DATE, 'YYYY');

    LOCK TABLE ada_bankadvice IN SHARE ROW EXCLUSIVE MODE;

    SELECT COALESCE(
        MAX(RIGHT(bankadvicenumber, 5)::INTEGER),
        0
    ) + 1
    INTO last_number
    FROM ada_bankadvice
    WHERE bankadvicenumber LIKE 'BA-' || current_year || '%';

    new_number := 'BA-' ||
                  current_year ||
                  LPAD(last_number::TEXT, 5, '0');

    RETURN new_number;

END;
$$;


ALTER FUNCTION public.generate_bankadvicenumber() OWNER TO postgres;

--
-- TOC entry 246 (class 1255 OID 16511)
-- Name: generate_batchid(); Type: FUNCTION; Schema: public; Owner: postgres
--

CREATE FUNCTION public.generate_batchid() RETURNS text
    LANGUAGE plpgsql
    AS $$
DECLARE
    next_val INT;
BEGIN
    next_val := nextval('batchid_seq');
    RETURN LPAD(next_val::TEXT, 5, '0');
END;
$$;


ALTER FUNCTION public.generate_batchid() OWNER TO postgres;

--
-- TOC entry 284 (class 1255 OID 51379)
-- Name: set_updated_at(); Type: FUNCTION; Schema: public; Owner: postgres
--

CREATE FUNCTION public.set_updated_at() RETURNS trigger
    LANGUAGE plpgsql
    AS $$
BEGIN
    NEW.updated_at = CURRENT_TIMESTAMP;
    RETURN NEW;
END;
$$;


ALTER FUNCTION public.set_updated_at() OWNER TO postgres;

--
-- TOC entry 220 (class 1259 OID 16512)
-- Name: advice_seq_2026; Type: SEQUENCE; Schema: public; Owner: postgres
--

CREATE SEQUENCE public.advice_seq_2026
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


ALTER SEQUENCE public.advice_seq_2026 OWNER TO postgres;

--
-- TOC entry 221 (class 1259 OID 16513)
-- Name: batchid_seq; Type: SEQUENCE; Schema: public; Owner: postgres
--

CREATE SEQUENCE public.batchid_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


ALTER SEQUENCE public.batchid_seq OWNER TO postgres;

SET default_tablespace = '';

SET default_table_access_method = heap;

--
-- TOC entry 243 (class 1259 OID 51326)
-- Name: login_attempts; Type: TABLE; Schema: public; Owner: postgres
--

CREATE TABLE public.login_attempts (
    attempt_key character(64) NOT NULL,
    failed_attempts integer DEFAULT 0 NOT NULL,
    window_started_at timestamp with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    locked_until timestamp with time zone
);


ALTER TABLE public.login_attempts OWNER TO postgres;

--
-- TOC entry 222 (class 1259 OID 16514)
-- Name: ada_bank; Type: TABLE; Schema: public; Owner: postgres
--

CREATE TABLE public.ada_bank (
    bank_id integer NOT NULL,
    bank_name character varying(50),
    user_id integer
);


ALTER TABLE public.ada_bank OWNER TO postgres;

--
-- TOC entry 223 (class 1259 OID 16518)
-- Name: ada_bank_bank_id_seq; Type: SEQUENCE; Schema: public; Owner: postgres
--

ALTER TABLE public.ada_bank ALTER COLUMN bank_id ADD GENERATED ALWAYS AS IDENTITY (
    SEQUENCE NAME public.ada_bank_bank_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1
);


--
-- TOC entry 224 (class 1259 OID 16519)
-- Name: ada_bankaccount_bank_id_seq; Type: SEQUENCE; Schema: public; Owner: postgres
--

CREATE SEQUENCE public.ada_bankaccount_bank_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


ALTER SEQUENCE public.ada_bankaccount_bank_id_seq OWNER TO postgres;

--
-- TOC entry 225 (class 1259 OID 16520)
-- Name: ada_bankaccountnumber; Type: TABLE; Schema: public; Owner: postgres
--

CREATE TABLE public.ada_bankaccountnumber (
    bankaccountnumber_id integer NOT NULL,
    account_number character varying(50),
    user_id integer,
    bank_id integer NOT NULL
);


ALTER TABLE public.ada_bankaccountnumber OWNER TO postgres;

--
-- TOC entry 226 (class 1259 OID 16525)
-- Name: ada_bankaccountnumber_bankaccountnumber_id_seq; Type: SEQUENCE; Schema: public; Owner: postgres
--

ALTER TABLE public.ada_bankaccountnumber ALTER COLUMN bankaccountnumber_id ADD GENERATED ALWAYS AS IDENTITY (
    SEQUENCE NAME public.ada_bankaccountnumber_bankaccountnumber_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1
);


--
-- TOC entry 227 (class 1259 OID 16526)
-- Name: ada_bankadvice; Type: TABLE; Schema: public; Owner: postgres
--

CREATE TABLE public.ada_bankadvice (
    advice_id integer NOT NULL,
    bank_id integer,
    fund_id integer,
    bank_account_id integer,
    obr_account_code character varying(30),
    particulars text,
    payee_id integer,
    check_number character varying(30),
    amount numeric(15,2),
    tax1 numeric(15,2),
    tax2 numeric(15,2),
    tax3 numeric(15,2),
    tax5 numeric(15,2),
    tax10 numeric(15,2),
    voucher_no character varying(30),
    check_date date,
    advice_date timestamp with time zone,
    user_id integer,
    bankadvicenumber character varying(15),
    status character varying(25),
    batch_id text
);


ALTER TABLE public.ada_bankadvice OWNER TO postgres;

--
-- TOC entry 228 (class 1259 OID 16532)
-- Name: ada_bankadvice_advice_id_seq; Type: SEQUENCE; Schema: public; Owner: postgres
--

ALTER TABLE public.ada_bankadvice ALTER COLUMN advice_id ADD GENERATED ALWAYS AS IDENTITY (
    SEQUENCE NAME public.ada_bankadvice_advice_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1
);


--
-- TOC entry 229 (class 1259 OID 16533)
-- Name: ada_bankadvicehistory; Type: TABLE; Schema: public; Owner: postgres
--

CREATE TABLE public.ada_bankadvicehistory (
    history_id integer NOT NULL,
    bank_id integer,
    fund_id integer,
    bank_account_id integer,
    obr_account_code character varying(30),
    particulars text,
    payee_id integer,
    check_number text,
    amount numeric(15,2),
    tax1 numeric(15,2),
    tax2 numeric(15,2),
    tax3 numeric(15,2),
    tax5 numeric(15,2),
    tax10 numeric(15,2),
    voucher_no character varying(30),
    check_date date,
    advice_date timestamp with time zone,
    user_id integer,
    advice_id integer,
    bankadvicenumber character varying(15),
    batch_id text
);


ALTER TABLE public.ada_bankadvicehistory OWNER TO postgres;

--
-- TOC entry 230 (class 1259 OID 16539)
-- Name: ada_bankadvicehistory_history_id_seq; Type: SEQUENCE; Schema: public; Owner: postgres
--

ALTER TABLE public.ada_bankadvicehistory ALTER COLUMN history_id ADD GENERATED ALWAYS AS IDENTITY (
    SEQUENCE NAME public.ada_bankadvicehistory_history_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1
);


--
-- TOC entry 231 (class 1259 OID 16540)
-- Name: ada_fund; Type: TABLE; Schema: public; Owner: postgres
--

CREATE TABLE public.ada_fund (
    fund_id integer NOT NULL,
    fund_name character varying(30),
    user_id integer
);


ALTER TABLE public.ada_fund OWNER TO postgres;

--
-- TOC entry 232 (class 1259 OID 16544)
-- Name: ada_fund_fund_id_seq; Type: SEQUENCE; Schema: public; Owner: postgres
--

ALTER TABLE public.ada_fund ALTER COLUMN fund_id ADD GENERATED ALWAYS AS IDENTITY (
    SEQUENCE NAME public.ada_fund_fund_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1
);


--
-- TOC entry 233 (class 1259 OID 16545)
-- Name: ada_payeeindividualinfo; Type: TABLE; Schema: public; Owner: postgres
--

CREATE TABLE public.ada_payeeindividualinfo (
    payee_id integer NOT NULL,
    payee character varying(100),
    user_id integer,
    tin_no character varying(20)
);


ALTER TABLE public.ada_payeeindividualinfo OWNER TO postgres;

--
-- TOC entry 234 (class 1259 OID 16549)
-- Name: ada_payeeindividualinfo_payee_id_seq; Type: SEQUENCE; Schema: public; Owner: postgres
--

ALTER TABLE public.ada_payeeindividualinfo ALTER COLUMN payee_id ADD GENERATED ALWAYS AS IDENTITY (
    SEQUENCE NAME public.ada_payeeindividualinfo_payee_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1
);


--
-- TOC entry 235 (class 1259 OID 16550)
-- Name: ada_payeesbusinessinfo; Type: TABLE; Schema: public; Owner: postgres
--

CREATE TABLE public.ada_payeesbusinessinfo (
    payee_id integer NOT NULL,
    payee_name character varying(150),
    business_address character varying(150),
    zip_code character varying(30),
    foreign_address character varying(10),
    type_of_registration character varying(30),
    proprietorship character varying(25),
    tin_no character varying(30),
    user_id integer
);


ALTER TABLE public.ada_payeesbusinessinfo OWNER TO postgres;

--
-- TOC entry 236 (class 1259 OID 16554)
-- Name: ada_payeesbusinessinfo_payee_id_seq; Type: SEQUENCE; Schema: public; Owner: postgres
--

ALTER TABLE public.ada_payeesbusinessinfo ALTER COLUMN payee_id ADD GENERATED ALWAYS AS IDENTITY (
    SEQUENCE NAME public.ada_payeesbusinessinfo_payee_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1
);


--
-- TOC entry 237 (class 1259 OID 16555)
-- Name: ada_signatory; Type: TABLE; Schema: public; Owner: postgres
--

CREATE TABLE public.ada_signatory (
    signatory_id integer NOT NULL,
    name character varying(50) NOT NULL,
    designation character varying(50) NOT NULL,
    status character varying(10) NOT NULL,
    user_id integer NOT NULL
);


ALTER TABLE public.ada_signatory OWNER TO postgres;

--
-- TOC entry 238 (class 1259 OID 16563)
-- Name: ada_signatory_signatory_id_seq; Type: SEQUENCE; Schema: public; Owner: postgres
--

ALTER TABLE public.ada_signatory ALTER COLUMN signatory_id ADD GENERATED ALWAYS AS IDENTITY (
    SEQUENCE NAME public.ada_signatory_signatory_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1
);


--
-- TOC entry 239 (class 1259 OID 16564)
-- Name: ada_transmittalhistory; Type: TABLE; Schema: public; Owner: postgres
--

CREATE TABLE public.ada_transmittalhistory (
    transmittal_id integer NOT NULL,
    transaction character varying(30),
    destination character varying(30),
    remarks text,
    transaction_date timestamp with time zone,
    user_id integer,
    status character varying(30),
    advice_id integer
);


ALTER TABLE public.ada_transmittalhistory OWNER TO postgres;

--
-- TOC entry 240 (class 1259 OID 16570)
-- Name: ada_transmittalhistory_transmittal_id_seq; Type: SEQUENCE; Schema: public; Owner: postgres
--

ALTER TABLE public.ada_transmittalhistory ALTER COLUMN transmittal_id ADD GENERATED ALWAYS AS IDENTITY (
    SEQUENCE NAME public.ada_transmittalhistory_transmittal_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1
);


--
-- TOC entry 241 (class 1259 OID 16571)
-- Name: "user"; Type: TABLE; Schema: public; Owner: postgres
--

CREATE TABLE public."user" (
    user_id integer NOT NULL,
    first_name character varying(20),
    middle_name character varying(20),
    last_name character varying(20),
    username character varying(20),
    password character varying(255),
    user_role character varying(10)
);


ALTER TABLE public."user" OWNER TO postgres;

--
-- TOC entry 242 (class 1259 OID 24592)
-- Name: user_profile_photos; Type: TABLE; Schema: public; Owner: postgres
--

CREATE TABLE public.user_profile_photos (
    user_id integer NOT NULL,
    photo_path text NOT NULL,
    updated_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP NOT NULL
);


ALTER TABLE public.user_profile_photos OWNER TO postgres;

--
-- TOC entry 4880 (class 2606 OID 51335)
-- Name: login_attempts login_attempts_pkey; Type: CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.login_attempts
    ADD CONSTRAINT login_attempts_pkey PRIMARY KEY (attempt_key);


--
-- TOC entry 4856 (class 2606 OID 16576)
-- Name: ada_bank ada_bank_pkey; Type: CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.ada_bank
    ADD CONSTRAINT ada_bank_pkey PRIMARY KEY (bank_id);


--
-- TOC entry 4858 (class 2606 OID 16578)
-- Name: ada_bankaccountnumber ada_bankaccountnumber_pkey; Type: CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.ada_bankaccountnumber
    ADD CONSTRAINT ada_bankaccountnumber_pkey PRIMARY KEY (bankaccountnumber_id);


--
-- TOC entry 4860 (class 2606 OID 16580)
-- Name: ada_bankadvice ada_bankadvice_pkey; Type: CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.ada_bankadvice
    ADD CONSTRAINT ada_bankadvice_pkey PRIMARY KEY (advice_id);


--
-- TOC entry 4864 (class 2606 OID 16582)
-- Name: ada_bankadvicehistory ada_bankadvicehistory_pkey; Type: CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.ada_bankadvicehistory
    ADD CONSTRAINT ada_bankadvicehistory_pkey PRIMARY KEY (history_id);


--
-- TOC entry 4866 (class 2606 OID 16584)
-- Name: ada_fund ada_fund_pkey; Type: CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.ada_fund
    ADD CONSTRAINT ada_fund_pkey PRIMARY KEY (fund_id);


--
-- TOC entry 4868 (class 2606 OID 16586)
-- Name: ada_payeeindividualinfo ada_payeeindividualinfo_pkey; Type: CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.ada_payeeindividualinfo
    ADD CONSTRAINT ada_payeeindividualinfo_pkey PRIMARY KEY (payee_id);


--
-- TOC entry 4870 (class 2606 OID 16588)
-- Name: ada_payeesbusinessinfo ada_payeesbusinessinfo_pkey; Type: CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.ada_payeesbusinessinfo
    ADD CONSTRAINT ada_payeesbusinessinfo_pkey PRIMARY KEY (payee_id);


--
-- TOC entry 4872 (class 2606 OID 16590)
-- Name: ada_signatory ada_signatory_pkey; Type: CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.ada_signatory
    ADD CONSTRAINT ada_signatory_pkey PRIMARY KEY (signatory_id);


--
-- TOC entry 4874 (class 2606 OID 16592)
-- Name: ada_transmittalhistory ada_transmittalhistory_pkey; Type: CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.ada_transmittalhistory
    ADD CONSTRAINT ada_transmittalhistory_pkey PRIMARY KEY (transmittal_id);


--
-- TOC entry 4876 (class 2606 OID 16594)
-- Name: "user" user_pkey; Type: CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public."user"
    ADD CONSTRAINT user_pkey PRIMARY KEY (user_id);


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


--
-- TOC entry 4862 (class 2606 OID 16596)
-- Name: ada_bankadvice uq_ada_bankadvice_bankadvicenumber; Type: CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.ada_bankadvice
    ADD CONSTRAINT uq_ada_bankadvice_bankadvicenumber UNIQUE (bankadvicenumber);


--
-- TOC entry 4878 (class 2606 OID 24602)
-- Name: user_profile_photos user_profile_photos_pkey; Type: CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.user_profile_photos
    ADD CONSTRAINT user_profile_photos_pkey PRIMARY KEY (user_id);


--
-- TOC entry 4881 (class 2606 OID 16597)
-- Name: ada_bankaccountnumber fk_bankaccountnumber_bank; Type: FK CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.ada_bankaccountnumber
    ADD CONSTRAINT fk_bankaccountnumber_bank FOREIGN KEY (bank_id) REFERENCES public.ada_bank(bank_id);


--
-- TOC entry 4882 (class 2606 OID 24603)
-- Name: user_profile_photos user_profile_photos_user_id_fkey; Type: FK CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.user_profile_photos
    ADD CONSTRAINT user_profile_photos_user_id_fkey FOREIGN KEY (user_id) REFERENCES public."user"(user_id) ON DELETE CASCADE;


--
-- Default administrator account
--

UPDATE public."user"
SET first_name = 'Ada',
    middle_name = NULL,
    last_name = 'Administrator',
    password = '$2y$12$kaPjAGCJKDNMbjmScstNdeWyPLsqkrFgkWNR83KE9EcHJEeGL1Yca',
    user_role = 'admin'
WHERE lower(username) = lower('ada.admin');

INSERT INTO public."user"
    (user_id, first_name, middle_name, last_name, username, password, user_role)
SELECT COALESCE(MAX(u.user_id), 0) + 1,
       'Ada',
       NULL,
       'Administrator',
       'ada.admin',
       '$2y$12$kaPjAGCJKDNMbjmScstNdeWyPLsqkrFgkWNR83KE9EcHJEeGL1Yca',
       'admin'
FROM public."user" u
WHERE NOT EXISTS (
    SELECT 1
    FROM public."user" existing
    WHERE lower(existing.username) = lower('ada.admin')
);

INSERT INTO public.user_module_access (user_id, module_code, module_role)
SELECT user_id, 'bank-advice', lower(trim(user_role))
FROM public."user"
WHERE lower(trim(COALESCE(user_role, ''))) IN ('drafter', 'reviewer', 'approver', 'admin', 'administrator')
ON CONFLICT (user_id, module_code) DO NOTHING;


-- Book Keeping accounting tables (schema only; standalone Book Keeping sample rows are excluded).
CREATE TABLE public.bk_accounts (
    account_id integer GENERATED BY DEFAULT AS IDENTITY PRIMARY KEY,
    account_code character varying(20) NOT NULL UNIQUE,
    account_name character varying(150) NOT NULL,
    account_type character varying(20) NOT NULL,
    normal_balance character varying(10) NOT NULL,
    status character varying(10) DEFAULT 'Active' NOT NULL,
    created_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    updated_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    parent_code character varying(50),
    CONSTRAINT bk_accounts_account_type_check CHECK (account_type IN ('Asset', 'Liability', 'Equity', 'Expense', 'Income')),
    CONSTRAINT bk_accounts_normal_balance_check CHECK (normal_balance IN ('Debit', 'Credit')),
    CONSTRAINT bk_accounts_status_check CHECK (status IN ('Active', 'Inactive')),
    CONSTRAINT bk_accounts_fk_parent FOREIGN KEY (parent_code) REFERENCES public.bk_accounts(account_code)
);

CREATE TABLE public.bk_journal_entries (
    entry_id integer GENERATED BY DEFAULT AS IDENTITY PRIMARY KEY,
    entry_date date NOT NULL,
    reference_no character varying(50) NOT NULL,
    description character varying(255) DEFAULT NULL,
    total_debit numeric(15,2) DEFAULT 0 NOT NULL,
    total_credit numeric(15,2) DEFAULT 0 NOT NULL,
    status character varying(10) DEFAULT 'Posted' NOT NULL,
    created_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    fund character varying(50),
    transaction_type character varying(50),
    CONSTRAINT bk_journal_entries_status_check CHECK (status IN ('Posted', 'Void')),
    CONSTRAINT bk_journal_entries_reference_no_key UNIQUE (reference_no)
);

CREATE TABLE public.bk_journal_entry_details (
    detail_id integer GENERATED BY DEFAULT AS IDENTITY PRIMARY KEY,
    entry_id integer NOT NULL,
    account_code character varying(20) NOT NULL,
    debit numeric(15,2) DEFAULT 0 NOT NULL,
    credit numeric(15,2) DEFAULT 0 NOT NULL,
    line_memo character varying(255) DEFAULT NULL,
    CONSTRAINT bk_journal_entry_details_one_side_check CHECK ((debit > 0 AND credit = 0) OR (credit > 0 AND debit = 0)),
    CONSTRAINT bk_journal_entry_details_account_fkey FOREIGN KEY (account_code) REFERENCES public.bk_accounts(account_code) ON DELETE RESTRICT,
    CONSTRAINT bk_journal_entry_details_entry_fkey FOREIGN KEY (entry_id) REFERENCES public.bk_journal_entries(entry_id) ON DELETE CASCADE
);

CREATE TABLE public.bk_journal_supporting_docs (
    id integer GENERATED BY DEFAULT AS IDENTITY PRIMARY KEY,
    entry_id integer NOT NULL,
    doc_date date,
    doc_type character varying(100),
    doc_number character varying(100),
    CONSTRAINT bk_journal_supporting_docs_entry_fkey FOREIGN KEY (entry_id) REFERENCES public.bk_journal_entries(entry_id)
);

CREATE INDEX bk_idx_accounts_status ON public.bk_accounts(status);
CREATE INDEX bk_idx_accounts_type ON public.bk_accounts(account_type);
CREATE INDEX bk_idx_jed_account_code ON public.bk_journal_entry_details(account_code);
CREATE INDEX bk_idx_jed_entry_id ON public.bk_journal_entry_details(entry_id);

CREATE TRIGGER bk_trg_accounts_updated_at
    BEFORE UPDATE ON public.bk_accounts
    FOR EACH ROW EXECUTE FUNCTION public.set_updated_at();


-- Completed on 2026-12-18 14:29:59

--
-- PostgreSQL database dump complete
--

\unrestrict ooR7gnFyeJ8qaHTFhc0aDMrRN5N1LqXe5aGjyqErwbUcq7wSWxICrpisryhmlZ4

