--
-- PostgreSQL database dump
--

\restrict FusnrbEzfXsMyuX3vhigt69J3OsP6AvKWaFgGq4cFXI0h5SaOaH2ms3WfTbi1Ih

-- Dumped from database version 18.6
-- Dumped by pg_dump version 18.6

-- Started on 2026-12-28 13:48:36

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
-- TOC entry 2 (class 3079 OID 51864)
-- Name: pgcrypto; Type: EXTENSION; Schema: -; Owner: -
--

CREATE EXTENSION IF NOT EXISTS pgcrypto WITH SCHEMA public;


--
-- TOC entry 5117 (class 0 OID 0)
-- Dependencies: 2
-- Name: EXTENSION pgcrypto; Type: COMMENT; Schema: -; Owner: 
--

COMMENT ON EXTENSION pgcrypto IS 'cryptographic functions';


--
-- TOC entry 301 (class 1255 OID 51902)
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
-- TOC entry 302 (class 1255 OID 51903)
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
-- TOC entry 303 (class 1255 OID 51904)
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
-- TOC entry 304 (class 1255 OID 51905)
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

SET default_tablespace = '';

SET default_table_access_method = heap;

--
-- TOC entry 223 (class 1259 OID 51916)
-- Name: ada_bank; Type: TABLE; Schema: public; Owner: postgres
--

CREATE TABLE public.ada_bank (
    bank_id integer NOT NULL,
    bank_name character varying(50),
    user_id integer
);


ALTER TABLE public.ada_bank OWNER TO postgres;

--
-- TOC entry 224 (class 1259 OID 51920)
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
-- TOC entry 225 (class 1259 OID 51921)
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
-- TOC entry 226 (class 1259 OID 51922)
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
-- TOC entry 227 (class 1259 OID 51927)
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
-- TOC entry 228 (class 1259 OID 51928)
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
-- TOC entry 229 (class 1259 OID 51934)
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
-- TOC entry 230 (class 1259 OID 51935)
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
-- TOC entry 231 (class 1259 OID 51941)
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
-- TOC entry 232 (class 1259 OID 51942)
-- Name: ada_fund; Type: TABLE; Schema: public; Owner: postgres
--

CREATE TABLE public.ada_fund (
    fund_id integer NOT NULL,
    fund_name character varying(30),
    user_id integer
);


ALTER TABLE public.ada_fund OWNER TO postgres;

--
-- TOC entry 233 (class 1259 OID 51946)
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
-- TOC entry 234 (class 1259 OID 51947)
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
-- TOC entry 235 (class 1259 OID 51951)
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
-- TOC entry 236 (class 1259 OID 51952)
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
-- TOC entry 237 (class 1259 OID 51956)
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
-- TOC entry 238 (class 1259 OID 51957)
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
-- TOC entry 239 (class 1259 OID 51965)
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
-- TOC entry 240 (class 1259 OID 51966)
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
-- TOC entry 241 (class 1259 OID 51972)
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
-- TOC entry 220 (class 1259 OID 51906)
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
-- TOC entry 221 (class 1259 OID 51907)
-- Name: batchid_seq; Type: SEQUENCE; Schema: public; Owner: postgres
--

CREATE SEQUENCE public.batchid_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


ALTER SEQUENCE public.batchid_seq OWNER TO postgres;

--
-- TOC entry 245 (class 1259 OID 67317)
-- Name: bk_accounts; Type: TABLE; Schema: public; Owner: postgres
--

CREATE TABLE public.bk_accounts (
    account_id integer NOT NULL,
    account_code character varying(20) NOT NULL,
    account_name character varying(150) NOT NULL,
    account_type character varying(20) NOT NULL,
    normal_balance character varying(10) NOT NULL,
    status character varying(10) DEFAULT 'Active'::character varying NOT NULL,
    created_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    updated_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    parent_code character varying(50),
    CONSTRAINT bk_accounts_account_type_check CHECK (((account_type)::text = ANY ((ARRAY['Asset'::character varying, 'Liability'::character varying, 'Equity'::character varying, 'Expense'::character varying, 'Income'::character varying])::text[]))),
    CONSTRAINT bk_accounts_normal_balance_check CHECK (((normal_balance)::text = ANY ((ARRAY['Debit'::character varying, 'Credit'::character varying])::text[]))),
    CONSTRAINT bk_accounts_status_check CHECK (((status)::text = ANY ((ARRAY['Active'::character varying, 'Inactive'::character varying])::text[])))
);


ALTER TABLE public.bk_accounts OWNER TO postgres;

--
-- TOC entry 244 (class 1259 OID 67316)
-- Name: bk_accounts_account_id_seq; Type: SEQUENCE; Schema: public; Owner: postgres
--

ALTER TABLE public.bk_accounts ALTER COLUMN account_id ADD GENERATED BY DEFAULT AS IDENTITY (
    SEQUENCE NAME public.bk_accounts_account_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1
);


--
-- TOC entry 247 (class 1259 OID 67344)
-- Name: bk_journal_entries; Type: TABLE; Schema: public; Owner: postgres
--

CREATE TABLE public.bk_journal_entries (
    entry_id integer NOT NULL,
    entry_date date NOT NULL,
    reference_no character varying(50) NOT NULL,
    description character varying(255) DEFAULT NULL::character varying,
    total_debit numeric(15,2) DEFAULT 0 NOT NULL,
    total_credit numeric(15,2) DEFAULT 0 NOT NULL,
    status character varying(10) DEFAULT 'Posted'::character varying NOT NULL,
    created_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    fund character varying(50),
    transaction_type character varying(50),
    CONSTRAINT bk_journal_entries_status_check CHECK (((status)::text = ANY ((ARRAY['Posted'::character varying, 'Void'::character varying])::text[])))
);


ALTER TABLE public.bk_journal_entries OWNER TO postgres;

--
-- TOC entry 246 (class 1259 OID 67343)
-- Name: bk_journal_entries_entry_id_seq; Type: SEQUENCE; Schema: public; Owner: postgres
--

ALTER TABLE public.bk_journal_entries ALTER COLUMN entry_id ADD GENERATED BY DEFAULT AS IDENTITY (
    SEQUENCE NAME public.bk_journal_entries_entry_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1
);


--
-- TOC entry 249 (class 1259 OID 67365)
-- Name: bk_journal_entry_details; Type: TABLE; Schema: public; Owner: postgres
--

CREATE TABLE public.bk_journal_entry_details (
    detail_id integer NOT NULL,
    entry_id integer NOT NULL,
    account_code character varying(20) NOT NULL,
    debit numeric(15,2) DEFAULT 0 NOT NULL,
    credit numeric(15,2) DEFAULT 0 NOT NULL,
    line_memo character varying(255) DEFAULT NULL::character varying,
    CONSTRAINT bk_journal_entry_details_one_side_check CHECK ((((debit > (0)::numeric) AND (credit = (0)::numeric)) OR ((credit > (0)::numeric) AND (debit = (0)::numeric))))
);


ALTER TABLE public.bk_journal_entry_details OWNER TO postgres;

--
-- TOC entry 248 (class 1259 OID 67364)
-- Name: bk_journal_entry_details_detail_id_seq; Type: SEQUENCE; Schema: public; Owner: postgres
--

ALTER TABLE public.bk_journal_entry_details ALTER COLUMN detail_id ADD GENERATED BY DEFAULT AS IDENTITY (
    SEQUENCE NAME public.bk_journal_entry_details_detail_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1
);


--
-- TOC entry 251 (class 1259 OID 67390)
-- Name: bk_journal_supporting_docs; Type: TABLE; Schema: public; Owner: postgres
--

CREATE TABLE public.bk_journal_supporting_docs (
    id integer NOT NULL,
    entry_id integer NOT NULL,
    doc_date date,
    doc_type character varying(100),
    doc_number character varying(100)
);


ALTER TABLE public.bk_journal_supporting_docs OWNER TO postgres;

--
-- TOC entry 250 (class 1259 OID 67389)
-- Name: bk_journal_supporting_docs_id_seq; Type: SEQUENCE; Schema: public; Owner: postgres
--

ALTER TABLE public.bk_journal_supporting_docs ALTER COLUMN id ADD GENERATED BY DEFAULT AS IDENTITY (
    SEQUENCE NAME public.bk_journal_supporting_docs_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1
);


--
-- TOC entry 222 (class 1259 OID 51908)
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
-- TOC entry 242 (class 1259 OID 51973)
-- Name: user; Type: TABLE; Schema: public; Owner: postgres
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
-- TOC entry 252 (class 1259 OID 67424)
-- Name: user_module_access; Type: TABLE; Schema: public; Owner: postgres
--

CREATE TABLE public.user_module_access (
    user_id integer NOT NULL,
    module_code character varying(20) NOT NULL,
    module_role character varying(20) NOT NULL,
    created_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    CONSTRAINT user_module_access_module_check CHECK (((module_code)::text = ANY ((ARRAY['bank-advice'::character varying, 'book-keeping'::character varying])::text[]))),
    CONSTRAINT user_module_access_role_check CHECK (((((module_code)::text = 'bank-advice'::text) AND ((module_role)::text = ANY ((ARRAY['drafter'::character varying, 'reviewer'::character varying, 'approver'::character varying, 'admin'::character varying, 'administrator'::character varying])::text[]))) OR (((module_code)::text = 'book-keeping'::text) AND ((module_role)::text = 'drafter'::text))))
);


ALTER TABLE public.user_module_access OWNER TO postgres;

--
-- TOC entry 243 (class 1259 OID 51977)
-- Name: user_profile_photos; Type: TABLE; Schema: public; Owner: postgres
--

CREATE TABLE public.user_profile_photos (
    user_id integer NOT NULL,
    photo_path text NOT NULL,
    updated_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP NOT NULL
);


ALTER TABLE public.user_profile_photos OWNER TO postgres;

--
-- TOC entry 4904 (class 2606 OID 51989)
-- Name: ada_bank ada_bank_pkey; Type: CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.ada_bank
    ADD CONSTRAINT ada_bank_pkey PRIMARY KEY (bank_id);


--
-- TOC entry 4906 (class 2606 OID 51991)
-- Name: ada_bankaccountnumber ada_bankaccountnumber_pkey; Type: CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.ada_bankaccountnumber
    ADD CONSTRAINT ada_bankaccountnumber_pkey PRIMARY KEY (bankaccountnumber_id);


--
-- TOC entry 4913 (class 2606 OID 51993)
-- Name: ada_bankadvice ada_bankadvice_pkey; Type: CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.ada_bankadvice
    ADD CONSTRAINT ada_bankadvice_pkey PRIMARY KEY (advice_id);


--
-- TOC entry 4918 (class 2606 OID 51995)
-- Name: ada_bankadvicehistory ada_bankadvicehistory_pkey; Type: CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.ada_bankadvicehistory
    ADD CONSTRAINT ada_bankadvicehistory_pkey PRIMARY KEY (history_id);


--
-- TOC entry 4920 (class 2606 OID 51997)
-- Name: ada_fund ada_fund_pkey; Type: CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.ada_fund
    ADD CONSTRAINT ada_fund_pkey PRIMARY KEY (fund_id);


--
-- TOC entry 4922 (class 2606 OID 51999)
-- Name: ada_payeeindividualinfo ada_payeeindividualinfo_pkey; Type: CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.ada_payeeindividualinfo
    ADD CONSTRAINT ada_payeeindividualinfo_pkey PRIMARY KEY (payee_id);


--
-- TOC entry 4924 (class 2606 OID 52001)
-- Name: ada_payeesbusinessinfo ada_payeesbusinessinfo_pkey; Type: CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.ada_payeesbusinessinfo
    ADD CONSTRAINT ada_payeesbusinessinfo_pkey PRIMARY KEY (payee_id);


--
-- TOC entry 4926 (class 2606 OID 52003)
-- Name: ada_signatory ada_signatory_pkey; Type: CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.ada_signatory
    ADD CONSTRAINT ada_signatory_pkey PRIMARY KEY (signatory_id);


--
-- TOC entry 4928 (class 2606 OID 52005)
-- Name: ada_transmittalhistory ada_transmittalhistory_pkey; Type: CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.ada_transmittalhistory
    ADD CONSTRAINT ada_transmittalhistory_pkey PRIMARY KEY (transmittal_id);


--
-- TOC entry 4934 (class 2606 OID 67337)
-- Name: bk_accounts bk_accounts_account_code_key; Type: CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.bk_accounts
    ADD CONSTRAINT bk_accounts_account_code_key UNIQUE (account_code);


--
-- TOC entry 4936 (class 2606 OID 67335)
-- Name: bk_accounts bk_accounts_pkey; Type: CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.bk_accounts
    ADD CONSTRAINT bk_accounts_pkey PRIMARY KEY (account_id);


--
-- TOC entry 4940 (class 2606 OID 67361)
-- Name: bk_journal_entries bk_journal_entries_pkey; Type: CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.bk_journal_entries
    ADD CONSTRAINT bk_journal_entries_pkey PRIMARY KEY (entry_id);


--
-- TOC entry 4942 (class 2606 OID 67363)
-- Name: bk_journal_entries bk_journal_entries_reference_no_key; Type: CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.bk_journal_entries
    ADD CONSTRAINT bk_journal_entries_reference_no_key UNIQUE (reference_no);


--
-- TOC entry 4946 (class 2606 OID 67378)
-- Name: bk_journal_entry_details bk_journal_entry_details_pkey; Type: CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.bk_journal_entry_details
    ADD CONSTRAINT bk_journal_entry_details_pkey PRIMARY KEY (detail_id);


--
-- TOC entry 4948 (class 2606 OID 67396)
-- Name: bk_journal_supporting_docs bk_journal_supporting_docs_pkey; Type: CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.bk_journal_supporting_docs
    ADD CONSTRAINT bk_journal_supporting_docs_pkey PRIMARY KEY (id);


--
-- TOC entry 4902 (class 2606 OID 51987)
-- Name: login_attempts login_attempts_pkey; Type: CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.login_attempts
    ADD CONSTRAINT login_attempts_pkey PRIMARY KEY (attempt_key);


--
-- TOC entry 4916 (class 2606 OID 52009)
-- Name: ada_bankadvice uq_ada_bankadvice_bankadvicenumber; Type: CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.ada_bankadvice
    ADD CONSTRAINT uq_ada_bankadvice_bankadvicenumber UNIQUE (bankadvicenumber);


--
-- TOC entry 4950 (class 2606 OID 67435)
-- Name: user_module_access user_module_access_pkey; Type: CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.user_module_access
    ADD CONSTRAINT user_module_access_pkey PRIMARY KEY (user_id, module_code);


--
-- TOC entry 4930 (class 2606 OID 52007)
-- Name: user user_pkey; Type: CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public."user"
    ADD CONSTRAINT user_pkey PRIMARY KEY (user_id);


--
-- TOC entry 4932 (class 2606 OID 52011)
-- Name: user_profile_photos user_profile_photos_pkey; Type: CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.user_profile_photos
    ADD CONSTRAINT user_profile_photos_pkey PRIMARY KEY (user_id);


--
-- TOC entry 4907 (class 1259 OID 67312)
-- Name: ada_bankadvice_bank_account_id_idx; Type: INDEX; Schema: public; Owner: postgres
--

CREATE INDEX ada_bankadvice_bank_account_id_idx ON public.ada_bankadvice USING btree (bank_account_id);


--
-- TOC entry 4908 (class 1259 OID 67310)
-- Name: ada_bankadvice_bank_id_idx; Type: INDEX; Schema: public; Owner: postgres
--

CREATE INDEX ada_bankadvice_bank_id_idx ON public.ada_bankadvice USING btree (bank_id);


--
-- TOC entry 4909 (class 1259 OID 67315)
-- Name: ada_bankadvice_check_number_uq; Type: INDEX; Schema: public; Owner: postgres
--

CREATE UNIQUE INDEX ada_bankadvice_check_number_uq ON public.ada_bankadvice USING btree (btrim((check_number)::text)) WHERE ((check_number IS NOT NULL) AND (btrim((check_number)::text) <> ''::text));


--
-- TOC entry 4910 (class 1259 OID 67311)
-- Name: ada_bankadvice_fund_id_idx; Type: INDEX; Schema: public; Owner: postgres
--

CREATE INDEX ada_bankadvice_fund_id_idx ON public.ada_bankadvice USING btree (fund_id);


--
-- TOC entry 4911 (class 1259 OID 67313)
-- Name: ada_bankadvice_payee_id_idx; Type: INDEX; Schema: public; Owner: postgres
--

CREATE INDEX ada_bankadvice_payee_id_idx ON public.ada_bankadvice USING btree (payee_id);


--
-- TOC entry 4914 (class 1259 OID 67314)
-- Name: ada_bankadvice_user_id_idx; Type: INDEX; Schema: public; Owner: postgres
--

CREATE INDEX ada_bankadvice_user_id_idx ON public.ada_bankadvice USING btree (user_id);


--
-- TOC entry 4937 (class 1259 OID 67402)
-- Name: bk_idx_accounts_status; Type: INDEX; Schema: public; Owner: postgres
--

CREATE INDEX bk_idx_accounts_status ON public.bk_accounts USING btree (status);


--
-- TOC entry 4938 (class 1259 OID 67403)
-- Name: bk_idx_accounts_type; Type: INDEX; Schema: public; Owner: postgres
--

CREATE INDEX bk_idx_accounts_type ON public.bk_accounts USING btree (account_type);


--
-- TOC entry 4943 (class 1259 OID 67404)
-- Name: bk_idx_jed_account_code; Type: INDEX; Schema: public; Owner: postgres
--

CREATE INDEX bk_idx_jed_account_code ON public.bk_journal_entry_details USING btree (account_code);


--
-- TOC entry 4944 (class 1259 OID 67405)
-- Name: bk_idx_jed_entry_id; Type: INDEX; Schema: public; Owner: postgres
--

CREATE INDEX bk_idx_jed_entry_id ON public.bk_journal_entry_details USING btree (entry_id);


--
-- TOC entry 4963 (class 2620 OID 67406)
-- Name: bk_accounts bk_trg_accounts_updated_at; Type: TRIGGER; Schema: public; Owner: postgres
--

CREATE TRIGGER bk_trg_accounts_updated_at BEFORE UPDATE ON public.bk_accounts FOR EACH ROW EXECUTE FUNCTION public.set_updated_at();


--
-- TOC entry 4952 (class 2606 OID 67295)
-- Name: ada_bankadvice ada_bankadvice_account_fk; Type: FK CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.ada_bankadvice
    ADD CONSTRAINT ada_bankadvice_account_fk FOREIGN KEY (bank_account_id) REFERENCES public.ada_bankaccountnumber(bankaccountnumber_id);


--
-- TOC entry 4953 (class 2606 OID 67285)
-- Name: ada_bankadvice ada_bankadvice_bank_fk; Type: FK CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.ada_bankadvice
    ADD CONSTRAINT ada_bankadvice_bank_fk FOREIGN KEY (bank_id) REFERENCES public.ada_bank(bank_id);


--
-- TOC entry 4954 (class 2606 OID 67290)
-- Name: ada_bankadvice ada_bankadvice_fund_fk; Type: FK CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.ada_bankadvice
    ADD CONSTRAINT ada_bankadvice_fund_fk FOREIGN KEY (fund_id) REFERENCES public.ada_fund(fund_id);


--
-- TOC entry 4955 (class 2606 OID 67300)
-- Name: ada_bankadvice ada_bankadvice_payee_fk; Type: FK CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.ada_bankadvice
    ADD CONSTRAINT ada_bankadvice_payee_fk FOREIGN KEY (payee_id) REFERENCES public.ada_payeeindividualinfo(payee_id);


--
-- TOC entry 4956 (class 2606 OID 67305)
-- Name: ada_bankadvice ada_bankadvice_user_fk; Type: FK CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.ada_bankadvice
    ADD CONSTRAINT ada_bankadvice_user_fk FOREIGN KEY (user_id) REFERENCES public."user"(user_id);


--
-- TOC entry 4958 (class 2606 OID 67338)
-- Name: bk_accounts bk_accounts_fk_parent; Type: FK CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.bk_accounts
    ADD CONSTRAINT bk_accounts_fk_parent FOREIGN KEY (parent_code) REFERENCES public.bk_accounts(account_code);


--
-- TOC entry 4959 (class 2606 OID 67379)
-- Name: bk_journal_entry_details bk_journal_entry_details_account_fkey; Type: FK CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.bk_journal_entry_details
    ADD CONSTRAINT bk_journal_entry_details_account_fkey FOREIGN KEY (account_code) REFERENCES public.bk_accounts(account_code) ON DELETE RESTRICT;


--
-- TOC entry 4960 (class 2606 OID 67384)
-- Name: bk_journal_entry_details bk_journal_entry_details_entry_fkey; Type: FK CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.bk_journal_entry_details
    ADD CONSTRAINT bk_journal_entry_details_entry_fkey FOREIGN KEY (entry_id) REFERENCES public.bk_journal_entries(entry_id) ON DELETE CASCADE;


--
-- TOC entry 4961 (class 2606 OID 67397)
-- Name: bk_journal_supporting_docs bk_journal_supporting_docs_entry_fkey; Type: FK CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.bk_journal_supporting_docs
    ADD CONSTRAINT bk_journal_supporting_docs_entry_fkey FOREIGN KEY (entry_id) REFERENCES public.bk_journal_entries(entry_id);


--
-- TOC entry 4951 (class 2606 OID 52012)
-- Name: ada_bankaccountnumber fk_bankaccountnumber_bank; Type: FK CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.ada_bankaccountnumber
    ADD CONSTRAINT fk_bankaccountnumber_bank FOREIGN KEY (bank_id) REFERENCES public.ada_bank(bank_id);


--
-- TOC entry 4962 (class 2606 OID 67436)
-- Name: user_module_access user_module_access_user_fkey; Type: FK CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.user_module_access
    ADD CONSTRAINT user_module_access_user_fkey FOREIGN KEY (user_id) REFERENCES public."user"(user_id) ON DELETE CASCADE;


--
-- TOC entry 4957 (class 2606 OID 52017)
-- Name: user_profile_photos user_profile_photos_user_id_fkey; Type: FK CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.user_profile_photos
    ADD CONSTRAINT user_profile_photos_user_id_fkey FOREIGN KEY (user_id) REFERENCES public."user"(user_id) ON DELETE CASCADE;


--
-- TOC entry 5116 (class 0 OID 0)
-- Dependencies: 6
-- Name: SCHEMA public; Type: ACL; Schema: -; Owner: pg_database_owner
--

GRANT USAGE ON SCHEMA public TO bankadvice_app;


--
-- TOC entry 5118 (class 0 OID 0)
-- Dependencies: 296
-- Name: FUNCTION armor(bytea); Type: ACL; Schema: public; Owner: postgres
--

GRANT ALL ON FUNCTION public.armor(bytea) TO bankadvice_app;


--
-- TOC entry 5119 (class 0 OID 0)
-- Dependencies: 297
-- Name: FUNCTION armor(bytea, text[], text[]); Type: ACL; Schema: public; Owner: postgres
--

GRANT ALL ON FUNCTION public.armor(bytea, text[], text[]) TO bankadvice_app;


--
-- TOC entry 5120 (class 0 OID 0)
-- Dependencies: 258
-- Name: FUNCTION crypt(text, text); Type: ACL; Schema: public; Owner: postgres
--

GRANT ALL ON FUNCTION public.crypt(text, text) TO bankadvice_app;


--
-- TOC entry 5121 (class 0 OID 0)
-- Dependencies: 299
-- Name: FUNCTION dearmor(text); Type: ACL; Schema: public; Owner: postgres
--

GRANT ALL ON FUNCTION public.dearmor(text) TO bankadvice_app;


--
-- TOC entry 5122 (class 0 OID 0)
-- Dependencies: 262
-- Name: FUNCTION decrypt(bytea, bytea, text); Type: ACL; Schema: public; Owner: postgres
--

GRANT ALL ON FUNCTION public.decrypt(bytea, bytea, text) TO bankadvice_app;


--
-- TOC entry 5123 (class 0 OID 0)
-- Dependencies: 264
-- Name: FUNCTION decrypt_iv(bytea, bytea, bytea, text); Type: ACL; Schema: public; Owner: postgres
--

GRANT ALL ON FUNCTION public.decrypt_iv(bytea, bytea, bytea, text) TO bankadvice_app;


--
-- TOC entry 5124 (class 0 OID 0)
-- Dependencies: 255
-- Name: FUNCTION digest(bytea, text); Type: ACL; Schema: public; Owner: postgres
--

GRANT ALL ON FUNCTION public.digest(bytea, text) TO bankadvice_app;


--
-- TOC entry 5125 (class 0 OID 0)
-- Dependencies: 254
-- Name: FUNCTION digest(text, text); Type: ACL; Schema: public; Owner: postgres
--

GRANT ALL ON FUNCTION public.digest(text, text) TO bankadvice_app;


--
-- TOC entry 5126 (class 0 OID 0)
-- Dependencies: 261
-- Name: FUNCTION encrypt(bytea, bytea, text); Type: ACL; Schema: public; Owner: postgres
--

GRANT ALL ON FUNCTION public.encrypt(bytea, bytea, text) TO bankadvice_app;


--
-- TOC entry 5127 (class 0 OID 0)
-- Dependencies: 263
-- Name: FUNCTION encrypt_iv(bytea, bytea, bytea, text); Type: ACL; Schema: public; Owner: postgres
--

GRANT ALL ON FUNCTION public.encrypt_iv(bytea, bytea, bytea, text) TO bankadvice_app;


--
-- TOC entry 5128 (class 0 OID 0)
-- Dependencies: 253
-- Name: FUNCTION fips_mode(); Type: ACL; Schema: public; Owner: postgres
--

GRANT ALL ON FUNCTION public.fips_mode() TO bankadvice_app;


--
-- TOC entry 5129 (class 0 OID 0)
-- Dependencies: 265
-- Name: FUNCTION gen_random_bytes(integer); Type: ACL; Schema: public; Owner: postgres
--

GRANT ALL ON FUNCTION public.gen_random_bytes(integer) TO bankadvice_app;


--
-- TOC entry 5130 (class 0 OID 0)
-- Dependencies: 266
-- Name: FUNCTION gen_random_uuid(); Type: ACL; Schema: public; Owner: postgres
--

GRANT ALL ON FUNCTION public.gen_random_uuid() TO bankadvice_app;


--
-- TOC entry 5131 (class 0 OID 0)
-- Dependencies: 259
-- Name: FUNCTION gen_salt(text); Type: ACL; Schema: public; Owner: postgres
--

GRANT ALL ON FUNCTION public.gen_salt(text) TO bankadvice_app;


--
-- TOC entry 5132 (class 0 OID 0)
-- Dependencies: 260
-- Name: FUNCTION gen_salt(text, integer); Type: ACL; Schema: public; Owner: postgres
--

GRANT ALL ON FUNCTION public.gen_salt(text, integer) TO bankadvice_app;


--
-- TOC entry 5133 (class 0 OID 0)
-- Dependencies: 301
-- Name: FUNCTION generate_advice_no(); Type: ACL; Schema: public; Owner: postgres
--

GRANT ALL ON FUNCTION public.generate_advice_no() TO bankadvice_app;


--
-- TOC entry 5134 (class 0 OID 0)
-- Dependencies: 302
-- Name: FUNCTION generate_bankadvicenumber(); Type: ACL; Schema: public; Owner: postgres
--

GRANT ALL ON FUNCTION public.generate_bankadvicenumber() TO bankadvice_app;


--
-- TOC entry 5135 (class 0 OID 0)
-- Dependencies: 303
-- Name: FUNCTION generate_batchid(); Type: ACL; Schema: public; Owner: postgres
--

GRANT ALL ON FUNCTION public.generate_batchid() TO bankadvice_app;


--
-- TOC entry 5136 (class 0 OID 0)
-- Dependencies: 257
-- Name: FUNCTION hmac(bytea, bytea, text); Type: ACL; Schema: public; Owner: postgres
--

GRANT ALL ON FUNCTION public.hmac(bytea, bytea, text) TO bankadvice_app;


--
-- TOC entry 5137 (class 0 OID 0)
-- Dependencies: 256
-- Name: FUNCTION hmac(text, text, text); Type: ACL; Schema: public; Owner: postgres
--

GRANT ALL ON FUNCTION public.hmac(text, text, text) TO bankadvice_app;


--
-- TOC entry 5138 (class 0 OID 0)
-- Dependencies: 300
-- Name: FUNCTION pgp_armor_headers(text, OUT key text, OUT value text); Type: ACL; Schema: public; Owner: postgres
--

GRANT ALL ON FUNCTION public.pgp_armor_headers(text, OUT key text, OUT value text) TO bankadvice_app;


--
-- TOC entry 5139 (class 0 OID 0)
-- Dependencies: 295
-- Name: FUNCTION pgp_key_id(bytea); Type: ACL; Schema: public; Owner: postgres
--

GRANT ALL ON FUNCTION public.pgp_key_id(bytea) TO bankadvice_app;


--
-- TOC entry 5140 (class 0 OID 0)
-- Dependencies: 279
-- Name: FUNCTION pgp_pub_decrypt(bytea, bytea); Type: ACL; Schema: public; Owner: postgres
--

GRANT ALL ON FUNCTION public.pgp_pub_decrypt(bytea, bytea) TO bankadvice_app;


--
-- TOC entry 5141 (class 0 OID 0)
-- Dependencies: 281
-- Name: FUNCTION pgp_pub_decrypt(bytea, bytea, text); Type: ACL; Schema: public; Owner: postgres
--

GRANT ALL ON FUNCTION public.pgp_pub_decrypt(bytea, bytea, text) TO bankadvice_app;


--
-- TOC entry 5142 (class 0 OID 0)
-- Dependencies: 287
-- Name: FUNCTION pgp_pub_decrypt(bytea, bytea, text, text); Type: ACL; Schema: public; Owner: postgres
--

GRANT ALL ON FUNCTION public.pgp_pub_decrypt(bytea, bytea, text, text) TO bankadvice_app;


--
-- TOC entry 5143 (class 0 OID 0)
-- Dependencies: 280
-- Name: FUNCTION pgp_pub_decrypt_bytea(bytea, bytea); Type: ACL; Schema: public; Owner: postgres
--

GRANT ALL ON FUNCTION public.pgp_pub_decrypt_bytea(bytea, bytea) TO bankadvice_app;


--
-- TOC entry 5144 (class 0 OID 0)
-- Dependencies: 286
-- Name: FUNCTION pgp_pub_decrypt_bytea(bytea, bytea, text); Type: ACL; Schema: public; Owner: postgres
--

GRANT ALL ON FUNCTION public.pgp_pub_decrypt_bytea(bytea, bytea, text) TO bankadvice_app;


--
-- TOC entry 5145 (class 0 OID 0)
-- Dependencies: 288
-- Name: FUNCTION pgp_pub_decrypt_bytea(bytea, bytea, text, text); Type: ACL; Schema: public; Owner: postgres
--

GRANT ALL ON FUNCTION public.pgp_pub_decrypt_bytea(bytea, bytea, text, text) TO bankadvice_app;


--
-- TOC entry 5146 (class 0 OID 0)
-- Dependencies: 275
-- Name: FUNCTION pgp_pub_encrypt(text, bytea); Type: ACL; Schema: public; Owner: postgres
--

GRANT ALL ON FUNCTION public.pgp_pub_encrypt(text, bytea) TO bankadvice_app;


--
-- TOC entry 5147 (class 0 OID 0)
-- Dependencies: 277
-- Name: FUNCTION pgp_pub_encrypt(text, bytea, text); Type: ACL; Schema: public; Owner: postgres
--

GRANT ALL ON FUNCTION public.pgp_pub_encrypt(text, bytea, text) TO bankadvice_app;


--
-- TOC entry 5148 (class 0 OID 0)
-- Dependencies: 276
-- Name: FUNCTION pgp_pub_encrypt_bytea(bytea, bytea); Type: ACL; Schema: public; Owner: postgres
--

GRANT ALL ON FUNCTION public.pgp_pub_encrypt_bytea(bytea, bytea) TO bankadvice_app;


--
-- TOC entry 5149 (class 0 OID 0)
-- Dependencies: 278
-- Name: FUNCTION pgp_pub_encrypt_bytea(bytea, bytea, text); Type: ACL; Schema: public; Owner: postgres
--

GRANT ALL ON FUNCTION public.pgp_pub_encrypt_bytea(bytea, bytea, text) TO bankadvice_app;


--
-- TOC entry 5150 (class 0 OID 0)
-- Dependencies: 271
-- Name: FUNCTION pgp_sym_decrypt(bytea, text); Type: ACL; Schema: public; Owner: postgres
--

GRANT ALL ON FUNCTION public.pgp_sym_decrypt(bytea, text) TO bankadvice_app;


--
-- TOC entry 5151 (class 0 OID 0)
-- Dependencies: 273
-- Name: FUNCTION pgp_sym_decrypt(bytea, text, text); Type: ACL; Schema: public; Owner: postgres
--

GRANT ALL ON FUNCTION public.pgp_sym_decrypt(bytea, text, text) TO bankadvice_app;


--
-- TOC entry 5152 (class 0 OID 0)
-- Dependencies: 272
-- Name: FUNCTION pgp_sym_decrypt_bytea(bytea, text); Type: ACL; Schema: public; Owner: postgres
--

GRANT ALL ON FUNCTION public.pgp_sym_decrypt_bytea(bytea, text) TO bankadvice_app;


--
-- TOC entry 5153 (class 0 OID 0)
-- Dependencies: 274
-- Name: FUNCTION pgp_sym_decrypt_bytea(bytea, text, text); Type: ACL; Schema: public; Owner: postgres
--

GRANT ALL ON FUNCTION public.pgp_sym_decrypt_bytea(bytea, text, text) TO bankadvice_app;


--
-- TOC entry 5154 (class 0 OID 0)
-- Dependencies: 267
-- Name: FUNCTION pgp_sym_encrypt(text, text); Type: ACL; Schema: public; Owner: postgres
--

GRANT ALL ON FUNCTION public.pgp_sym_encrypt(text, text) TO bankadvice_app;


--
-- TOC entry 5155 (class 0 OID 0)
-- Dependencies: 269
-- Name: FUNCTION pgp_sym_encrypt(text, text, text); Type: ACL; Schema: public; Owner: postgres
--

GRANT ALL ON FUNCTION public.pgp_sym_encrypt(text, text, text) TO bankadvice_app;


--
-- TOC entry 5156 (class 0 OID 0)
-- Dependencies: 268
-- Name: FUNCTION pgp_sym_encrypt_bytea(bytea, text); Type: ACL; Schema: public; Owner: postgres
--

GRANT ALL ON FUNCTION public.pgp_sym_encrypt_bytea(bytea, text) TO bankadvice_app;


--
-- TOC entry 5157 (class 0 OID 0)
-- Dependencies: 270
-- Name: FUNCTION pgp_sym_encrypt_bytea(bytea, text, text); Type: ACL; Schema: public; Owner: postgres
--

GRANT ALL ON FUNCTION public.pgp_sym_encrypt_bytea(bytea, text, text) TO bankadvice_app;


--
-- TOC entry 5158 (class 0 OID 0)
-- Dependencies: 304
-- Name: FUNCTION set_updated_at(); Type: ACL; Schema: public; Owner: postgres
--

GRANT ALL ON FUNCTION public.set_updated_at() TO bankadvice_app;


--
-- TOC entry 5159 (class 0 OID 0)
-- Dependencies: 223
-- Name: TABLE ada_bank; Type: ACL; Schema: public; Owner: postgres
--

GRANT SELECT,INSERT,UPDATE ON TABLE public.ada_bank TO bankadvice_app;


--
-- TOC entry 5160 (class 0 OID 0)
-- Dependencies: 224
-- Name: SEQUENCE ada_bank_bank_id_seq; Type: ACL; Schema: public; Owner: postgres
--

GRANT SELECT,USAGE ON SEQUENCE public.ada_bank_bank_id_seq TO bankadvice_app;


--
-- TOC entry 5161 (class 0 OID 0)
-- Dependencies: 225
-- Name: SEQUENCE ada_bankaccount_bank_id_seq; Type: ACL; Schema: public; Owner: postgres
--

GRANT SELECT,USAGE ON SEQUENCE public.ada_bankaccount_bank_id_seq TO bankadvice_app;


--
-- TOC entry 5162 (class 0 OID 0)
-- Dependencies: 226
-- Name: TABLE ada_bankaccountnumber; Type: ACL; Schema: public; Owner: postgres
--

GRANT SELECT,INSERT,UPDATE ON TABLE public.ada_bankaccountnumber TO bankadvice_app;


--
-- TOC entry 5163 (class 0 OID 0)
-- Dependencies: 227
-- Name: SEQUENCE ada_bankaccountnumber_bankaccountnumber_id_seq; Type: ACL; Schema: public; Owner: postgres
--

GRANT SELECT,USAGE ON SEQUENCE public.ada_bankaccountnumber_bankaccountnumber_id_seq TO bankadvice_app;


--
-- TOC entry 5164 (class 0 OID 0)
-- Dependencies: 228
-- Name: TABLE ada_bankadvice; Type: ACL; Schema: public; Owner: postgres
--

GRANT SELECT,INSERT,UPDATE ON TABLE public.ada_bankadvice TO bankadvice_app;


--
-- TOC entry 5165 (class 0 OID 0)
-- Dependencies: 229
-- Name: SEQUENCE ada_bankadvice_advice_id_seq; Type: ACL; Schema: public; Owner: postgres
--

GRANT SELECT,USAGE ON SEQUENCE public.ada_bankadvice_advice_id_seq TO bankadvice_app;


--
-- TOC entry 5166 (class 0 OID 0)
-- Dependencies: 230
-- Name: TABLE ada_bankadvicehistory; Type: ACL; Schema: public; Owner: postgres
--

GRANT SELECT,INSERT,UPDATE ON TABLE public.ada_bankadvicehistory TO bankadvice_app;


--
-- TOC entry 5167 (class 0 OID 0)
-- Dependencies: 231
-- Name: SEQUENCE ada_bankadvicehistory_history_id_seq; Type: ACL; Schema: public; Owner: postgres
--

GRANT SELECT,USAGE ON SEQUENCE public.ada_bankadvicehistory_history_id_seq TO bankadvice_app;


--
-- TOC entry 5168 (class 0 OID 0)
-- Dependencies: 232
-- Name: TABLE ada_fund; Type: ACL; Schema: public; Owner: postgres
--

GRANT SELECT,INSERT,UPDATE ON TABLE public.ada_fund TO bankadvice_app;


--
-- TOC entry 5169 (class 0 OID 0)
-- Dependencies: 233
-- Name: SEQUENCE ada_fund_fund_id_seq; Type: ACL; Schema: public; Owner: postgres
--

GRANT SELECT,USAGE ON SEQUENCE public.ada_fund_fund_id_seq TO bankadvice_app;


--
-- TOC entry 5170 (class 0 OID 0)
-- Dependencies: 234
-- Name: TABLE ada_payeeindividualinfo; Type: ACL; Schema: public; Owner: postgres
--

GRANT SELECT,INSERT,UPDATE ON TABLE public.ada_payeeindividualinfo TO bankadvice_app;


--
-- TOC entry 5171 (class 0 OID 0)
-- Dependencies: 235
-- Name: SEQUENCE ada_payeeindividualinfo_payee_id_seq; Type: ACL; Schema: public; Owner: postgres
--

GRANT SELECT,USAGE ON SEQUENCE public.ada_payeeindividualinfo_payee_id_seq TO bankadvice_app;


--
-- TOC entry 5172 (class 0 OID 0)
-- Dependencies: 236
-- Name: TABLE ada_payeesbusinessinfo; Type: ACL; Schema: public; Owner: postgres
--

GRANT SELECT,INSERT,UPDATE ON TABLE public.ada_payeesbusinessinfo TO bankadvice_app;


--
-- TOC entry 5173 (class 0 OID 0)
-- Dependencies: 237
-- Name: SEQUENCE ada_payeesbusinessinfo_payee_id_seq; Type: ACL; Schema: public; Owner: postgres
--

GRANT SELECT,USAGE ON SEQUENCE public.ada_payeesbusinessinfo_payee_id_seq TO bankadvice_app;


--
-- TOC entry 5174 (class 0 OID 0)
-- Dependencies: 238
-- Name: TABLE ada_signatory; Type: ACL; Schema: public; Owner: postgres
--

GRANT SELECT,INSERT,UPDATE ON TABLE public.ada_signatory TO bankadvice_app;


--
-- TOC entry 5175 (class 0 OID 0)
-- Dependencies: 239
-- Name: SEQUENCE ada_signatory_signatory_id_seq; Type: ACL; Schema: public; Owner: postgres
--

GRANT SELECT,USAGE ON SEQUENCE public.ada_signatory_signatory_id_seq TO bankadvice_app;


--
-- TOC entry 5176 (class 0 OID 0)
-- Dependencies: 240
-- Name: TABLE ada_transmittalhistory; Type: ACL; Schema: public; Owner: postgres
--

GRANT SELECT,INSERT,DELETE,UPDATE ON TABLE public.ada_transmittalhistory TO bankadvice_app;


--
-- TOC entry 5177 (class 0 OID 0)
-- Dependencies: 241
-- Name: SEQUENCE ada_transmittalhistory_transmittal_id_seq; Type: ACL; Schema: public; Owner: postgres
--

GRANT SELECT,USAGE ON SEQUENCE public.ada_transmittalhistory_transmittal_id_seq TO bankadvice_app;


--
-- TOC entry 5178 (class 0 OID 0)
-- Dependencies: 220
-- Name: SEQUENCE advice_seq_2026; Type: ACL; Schema: public; Owner: postgres
--

GRANT SELECT,USAGE ON SEQUENCE public.advice_seq_2026 TO bankadvice_app;


--
-- TOC entry 5179 (class 0 OID 0)
-- Dependencies: 221
-- Name: SEQUENCE batchid_seq; Type: ACL; Schema: public; Owner: postgres
--

GRANT SELECT,USAGE ON SEQUENCE public.batchid_seq TO bankadvice_app;


--
-- TOC entry 5180 (class 0 OID 0)
-- Dependencies: 245
-- Name: TABLE bk_accounts; Type: ACL; Schema: public; Owner: postgres
--

GRANT SELECT,INSERT,DELETE,UPDATE ON TABLE public.bk_accounts TO bankadvice_app;


--
-- TOC entry 5181 (class 0 OID 0)
-- Dependencies: 244
-- Name: SEQUENCE bk_accounts_account_id_seq; Type: ACL; Schema: public; Owner: postgres
--

GRANT SELECT,USAGE ON SEQUENCE public.bk_accounts_account_id_seq TO bankadvice_app;


--
-- TOC entry 5182 (class 0 OID 0)
-- Dependencies: 247
-- Name: TABLE bk_journal_entries; Type: ACL; Schema: public; Owner: postgres
--

GRANT SELECT,INSERT,DELETE,UPDATE ON TABLE public.bk_journal_entries TO bankadvice_app;


--
-- TOC entry 5183 (class 0 OID 0)
-- Dependencies: 246
-- Name: SEQUENCE bk_journal_entries_entry_id_seq; Type: ACL; Schema: public; Owner: postgres
--

GRANT SELECT,USAGE ON SEQUENCE public.bk_journal_entries_entry_id_seq TO bankadvice_app;


--
-- TOC entry 5184 (class 0 OID 0)
-- Dependencies: 249
-- Name: TABLE bk_journal_entry_details; Type: ACL; Schema: public; Owner: postgres
--

GRANT SELECT,INSERT,DELETE,UPDATE ON TABLE public.bk_journal_entry_details TO bankadvice_app;


--
-- TOC entry 5185 (class 0 OID 0)
-- Dependencies: 248
-- Name: SEQUENCE bk_journal_entry_details_detail_id_seq; Type: ACL; Schema: public; Owner: postgres
--

GRANT SELECT,USAGE ON SEQUENCE public.bk_journal_entry_details_detail_id_seq TO bankadvice_app;


--
-- TOC entry 5186 (class 0 OID 0)
-- Dependencies: 251
-- Name: TABLE bk_journal_supporting_docs; Type: ACL; Schema: public; Owner: postgres
--

GRANT SELECT,INSERT,DELETE,UPDATE ON TABLE public.bk_journal_supporting_docs TO bankadvice_app;


--
-- TOC entry 5187 (class 0 OID 0)
-- Dependencies: 250
-- Name: SEQUENCE bk_journal_supporting_docs_id_seq; Type: ACL; Schema: public; Owner: postgres
--

GRANT SELECT,USAGE ON SEQUENCE public.bk_journal_supporting_docs_id_seq TO bankadvice_app;


--
-- TOC entry 5188 (class 0 OID 0)
-- Dependencies: 222
-- Name: TABLE login_attempts; Type: ACL; Schema: public; Owner: postgres
--

GRANT SELECT,INSERT,DELETE,UPDATE ON TABLE public.login_attempts TO bankadvice_app;


--
-- TOC entry 5189 (class 0 OID 0)
-- Dependencies: 242
-- Name: TABLE "user"; Type: ACL; Schema: public; Owner: postgres
--

GRANT SELECT,INSERT,UPDATE ON TABLE public."user" TO bankadvice_app;


--
-- TOC entry 5190 (class 0 OID 0)
-- Dependencies: 252
-- Name: TABLE user_module_access; Type: ACL; Schema: public; Owner: postgres
--

GRANT SELECT,INSERT,DELETE,UPDATE ON TABLE public.user_module_access TO bankadvice_app;


--
-- TOC entry 5191 (class 0 OID 0)
-- Dependencies: 243
-- Name: TABLE user_profile_photos; Type: ACL; Schema: public; Owner: postgres
--

GRANT SELECT,INSERT,UPDATE ON TABLE public.user_profile_photos TO bankadvice_app;


--
-- TOC entry 2174 (class 826 OID 67283)
-- Name: DEFAULT PRIVILEGES FOR SEQUENCES; Type: DEFAULT ACL; Schema: public; Owner: postgres
--

ALTER DEFAULT PRIVILEGES FOR ROLE postgres IN SCHEMA public GRANT SELECT,USAGE ON SEQUENCES TO bankadvice_app;


--
-- TOC entry 2175 (class 826 OID 67284)
-- Name: DEFAULT PRIVILEGES FOR FUNCTIONS; Type: DEFAULT ACL; Schema: public; Owner: postgres
--

ALTER DEFAULT PRIVILEGES FOR ROLE postgres IN SCHEMA public GRANT ALL ON FUNCTIONS TO bankadvice_app;


--
-- TOC entry 2173 (class 826 OID 67282)
-- Name: DEFAULT PRIVILEGES FOR TABLES; Type: DEFAULT ACL; Schema: public; Owner: postgres
--

ALTER DEFAULT PRIVILEGES FOR ROLE postgres IN SCHEMA public GRANT SELECT,INSERT,DELETE,UPDATE ON TABLES TO bankadvice_app;


-- Completed on 2026-12-28 13:48:36

--
-- PostgreSQL database dump complete
--

\unrestrict FusnrbEzfXsMyuX3vhigt69J3OsP6AvKWaFgGq4cFXI0h5SaOaH2ms3WfTbi1Ih

