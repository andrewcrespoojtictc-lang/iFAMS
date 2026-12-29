--
-- PostgreSQL database dump
--

\restrict CsIZywMnPanTEtjb8eAl18d4xPuHM1KrkVh3OASjs18lEcf2SCaV42zOtf7lid7

-- Dumped from database version 18.6
-- Dumped by pg_dump version 18.6

-- Started on 2026-12-21 11:23:24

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
-- TOC entry 227 (class 1255 OID 51478)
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
-- TOC entry 219 (class 1259 OID 51479)
-- Name: accounts; Type: TABLE; Schema: public; Owner: postgres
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
    CONSTRAINT accounts_account_type_check CHECK (((account_type)::text = ANY (ARRAY['Asset'::text, 'Liability'::text, 'Equity'::text, 'Expense'::text, 'Income'::text]))),
    CONSTRAINT accounts_normal_balance_check CHECK (((normal_balance)::text = ANY (ARRAY[('Debit'::character varying)::text, ('Credit'::character varying)::text]))),
    CONSTRAINT accounts_status_check CHECK (((status)::text = ANY (ARRAY[('Active'::character varying)::text, ('Inactive'::character varying)::text])))
);


ALTER TABLE public.bk_accounts OWNER TO postgres;

--
-- TOC entry 220 (class 1259 OID 51496)
-- Name: accounts_account_id_seq; Type: SEQUENCE; Schema: public; Owner: postgres
--

CREATE SEQUENCE public.bk_accounts_account_id_seq
    AS integer
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


ALTER SEQUENCE public.bk_accounts_account_id_seq OWNER TO postgres;

--
-- TOC entry 4961 (class 0 OID 0)
-- Dependencies: 220
-- Name: accounts_account_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: postgres
--

ALTER SEQUENCE public.bk_accounts_account_id_seq OWNED BY public.bk_accounts.account_id;


--
-- TOC entry 221 (class 1259 OID 51497)
-- Name: journal_entries; Type: TABLE; Schema: public; Owner: postgres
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
    source_advice_id integer,
    check_no character varying(30),
    CONSTRAINT bk_journal_entries_source_advice_uq UNIQUE (source_advice_id),
    CONSTRAINT bk_chk_je_status CHECK (((status)::text = ANY ((ARRAY['Posted'::character varying, 'For Review'::character varying, 'Void'::character varying])::text[])))
);

-- Per-year sequence state for transaction-safe journal reference allocation.
CREATE TABLE public.bk_journal_entry_ref_counters (
    year integer PRIMARY KEY,
    last_number integer NOT NULL DEFAULT 0 CHECK (last_number >= 0)
);


ALTER TABLE public.bk_journal_entries OWNER TO postgres;

--
-- TOC entry 222 (class 1259 OID 51513)
-- Name: journal_entries_entry_id_seq; Type: SEQUENCE; Schema: public; Owner: postgres
--

ALTER TABLE public.bk_journal_entries ALTER COLUMN entry_id ADD GENERATED ALWAYS AS IDENTITY (
    SEQUENCE NAME public.bk_journal_entries_entry_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1
);


--
-- TOC entry 223 (class 1259 OID 51514)
-- Name: journal_entry_details; Type: TABLE; Schema: public; Owner: postgres
--

CREATE TABLE public.bk_journal_entry_details (
    detail_id integer NOT NULL,
    entry_id integer NOT NULL,
    account_code character varying(20) NOT NULL,
    debit numeric(15,2) DEFAULT 0 NOT NULL,
    credit numeric(15,2) DEFAULT 0 NOT NULL,
    line_memo character varying(255) DEFAULT NULL::character varying,
    CONSTRAINT bk_chk_jed_one_side CHECK ((((debit > (0)::numeric) AND (credit = (0)::numeric)) OR ((credit > (0)::numeric) AND (debit = (0)::numeric))))
);


ALTER TABLE public.bk_journal_entry_details OWNER TO postgres;

--
-- TOC entry 224 (class 1259 OID 51526)
-- Name: journal_entry_details_detail_id_seq; Type: SEQUENCE; Schema: public; Owner: postgres
--

ALTER TABLE public.bk_journal_entry_details ALTER COLUMN detail_id ADD GENERATED ALWAYS AS IDENTITY (
    SEQUENCE NAME public.bk_journal_entry_details_detail_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1
);


--
-- TOC entry 225 (class 1259 OID 51527)
-- Name: journal_supporting_docs; Type: TABLE; Schema: public; Owner: postgres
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
-- TOC entry 226 (class 1259 OID 51532)
-- Name: journal_supporting_docs_id_seq; Type: SEQUENCE; Schema: public; Owner: postgres
--

ALTER TABLE public.bk_journal_supporting_docs ALTER COLUMN id ADD GENERATED ALWAYS AS IDENTITY (
    SEQUENCE NAME public.bk_journal_supporting_docs_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1
);


--
-- TOC entry 4771 (class 2604 OID 51533)
-- Name: accounts account_id; Type: DEFAULT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.bk_accounts ALTER COLUMN account_id SET DEFAULT nextval('public.bk_accounts_account_id_seq'::regclass);


--
-- TOC entry 4789 (class 2606 OID 51535)
-- Name: accounts bk_accounts_account_code_key; Type: CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.bk_accounts
    ADD CONSTRAINT bk_accounts_account_code_key UNIQUE (account_code);


--
-- TOC entry 4791 (class 2606 OID 51537)
-- Name: accounts bk_accounts_pkey; Type: CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.bk_accounts
    ADD CONSTRAINT bk_accounts_pkey PRIMARY KEY (account_id);


--
-- TOC entry 4795 (class 2606 OID 51539)
-- Name: journal_entries bk_journal_entries_pkey; Type: CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.bk_journal_entries
    ADD CONSTRAINT bk_journal_entries_pkey PRIMARY KEY (entry_id);


--
-- TOC entry 4801 (class 2606 OID 51541)
-- Name: journal_entry_details bk_journal_entry_details_pkey; Type: CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.bk_journal_entry_details
    ADD CONSTRAINT bk_journal_entry_details_pkey PRIMARY KEY (detail_id);


--
-- TOC entry 4803 (class 2606 OID 51543)
-- Name: journal_supporting_docs bk_journal_supporting_docs_pkey; Type: CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.bk_journal_supporting_docs
    ADD CONSTRAINT bk_journal_supporting_docs_pkey PRIMARY KEY (id);


--
-- TOC entry 4797 (class 2606 OID 51545)
-- Name: journal_entries bk_uq_reference_no; Type: CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.bk_journal_entries
    ADD CONSTRAINT bk_uq_reference_no UNIQUE (reference_no);


--
-- TOC entry 4792 (class 1259 OID 51546)
-- Name: bk_idx_accounts_status; Type: INDEX; Schema: public; Owner: postgres
--

CREATE INDEX bk_idx_accounts_status ON public.bk_accounts USING btree (status);


--
-- TOC entry 4793 (class 1259 OID 51547)
-- Name: bk_idx_accounts_type; Type: INDEX; Schema: public; Owner: postgres
--

CREATE INDEX bk_idx_accounts_type ON public.bk_accounts USING btree (account_type);


--
-- TOC entry 4798 (class 1259 OID 51548)
-- Name: bk_idx_jed_account_code; Type: INDEX; Schema: public; Owner: postgres
--

CREATE INDEX bk_idx_jed_account_code ON public.bk_journal_entry_details USING btree (account_code);


--
-- TOC entry 4799 (class 1259 OID 51549)
-- Name: bk_idx_jed_entry_id; Type: INDEX; Schema: public; Owner: postgres
--

CREATE INDEX bk_idx_jed_entry_id ON public.bk_journal_entry_details USING btree (entry_id);


--
-- TOC entry 4808 (class 2620 OID 51550)
-- Name: accounts bk_trg_accounts_updated_at; Type: TRIGGER; Schema: public; Owner: postgres
--

CREATE TRIGGER bk_trg_accounts_updated_at BEFORE UPDATE ON public.bk_accounts FOR EACH ROW EXECUTE FUNCTION public.set_updated_at();


--
-- TOC entry 4805 (class 2606 OID 51551)
-- Name: journal_entry_details bk_fk_jed_account; Type: FK CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.bk_journal_entry_details
    ADD CONSTRAINT bk_fk_jed_account FOREIGN KEY (account_code) REFERENCES public.bk_accounts(account_code) ON DELETE RESTRICT;


--
-- TOC entry 4806 (class 2606 OID 51556)
-- Name: journal_entry_details bk_fk_jed_entry; Type: FK CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.bk_journal_entry_details
    ADD CONSTRAINT bk_fk_jed_entry FOREIGN KEY (entry_id) REFERENCES public.bk_journal_entries(entry_id) ON DELETE CASCADE;


--
-- TOC entry 4804 (class 2606 OID 51561)
-- Name: accounts bk_fk_parent; Type: FK CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.bk_accounts
    ADD CONSTRAINT bk_fk_parent FOREIGN KEY (parent_code) REFERENCES public.bk_accounts(account_code);


--
-- TOC entry 4807 (class 2606 OID 51566)
-- Name: journal_supporting_docs bk_journal_supporting_docs_entry_id_fkey; Type: FK CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.bk_journal_supporting_docs
    ADD CONSTRAINT bk_journal_supporting_docs_entry_id_fkey FOREIGN KEY (entry_id) REFERENCES public.bk_journal_entries(entry_id);


-- Completed on 2026-12-21 11:23:25

--
-- PostgreSQL database dump complete
--

\unrestrict CsIZywMnPanTEtjb8eAl18d4xPuHM1KrkVh3OASjs18lEcf2SCaV42zOtf7lid7

