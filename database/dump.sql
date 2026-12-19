--
-- PostgreSQL database dump
--

\restrict ocdWa3BjXoiOx8FYmv5MeifkE6uvq6cQasAuC8nN5nAlQ4QH6k3GGsXxkf2wL8f

-- Dumped from database version 18.7
-- Dumped by pg_dump version 18.7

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

ALTER TABLE IF EXISTS ONLY public.users DROP CONSTRAINT IF EXISTS users_dormitory_id_fkey;
ALTER TABLE IF EXISTS ONLY public.users DROP CONSTRAINT IF EXISTS users_blocked_by_fkey;
DROP TRIGGER IF EXISTS trg_users_set_updated_at ON public.users;
DROP INDEX IF EXISTS public.idx_users_is_blocked;
DROP INDEX IF EXISTS public.idx_users_dormitory_id;
DROP INDEX IF EXISTS public.idx_users_blocked_by;
ALTER TABLE IF EXISTS ONLY public.users DROP CONSTRAINT IF EXISTS users_pkey;
ALTER TABLE IF EXISTS ONLY public.users DROP CONSTRAINT IF EXISTS users_email_key;
ALTER TABLE IF EXISTS ONLY public.users DROP CONSTRAINT IF EXISTS users_dormitory_id_identifier_key;
ALTER TABLE IF EXISTS ONLY public.schema_migrations DROP CONSTRAINT IF EXISTS schema_migrations_pkey;
ALTER TABLE IF EXISTS ONLY public.dormitories DROP CONSTRAINT IF EXISTS dormitories_pkey;
ALTER TABLE IF EXISTS ONLY public.dormitories DROP CONSTRAINT IF EXISTS dormitories_code_key;
ALTER TABLE IF EXISTS public.users ALTER COLUMN id DROP DEFAULT;
ALTER TABLE IF EXISTS public.dormitories ALTER COLUMN id DROP DEFAULT;
DROP SEQUENCE IF EXISTS public.users_id_seq;
DROP TABLE IF EXISTS public.users;
DROP TABLE IF EXISTS public.schema_migrations;
DROP SEQUENCE IF EXISTS public.dormitories_id_seq;
DROP TABLE IF EXISTS public.dormitories;
DROP FUNCTION IF EXISTS public.set_updated_at();
--
-- Name: set_updated_at(); Type: FUNCTION; Schema: public; Owner: -
--

CREATE FUNCTION public.set_updated_at() RETURNS trigger
    LANGUAGE plpgsql
    AS $$
BEGIN
    NEW.updated_at := CURRENT_TIMESTAMP;
    RETURN NEW;
END;
$$;


SET default_tablespace = '';

SET default_table_access_method = heap;

--
-- Name: dormitories; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.dormitories (
    id bigint NOT NULL,
    code character varying(16) NOT NULL,
    name character varying(80) NOT NULL,
    campus character varying(80) NOT NULL,
    address character varying(150) NOT NULL,
    description text DEFAULT ''::text NOT NULL,
    created_at timestamp with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL
);


--
-- Name: dormitories_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.dormitories_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: dormitories_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.dormitories_id_seq OWNED BY public.dormitories.id;


--
-- Name: schema_migrations; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.schema_migrations (
    version character varying(128) NOT NULL,
    applied_at timestamp with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    CONSTRAINT schema_migrations_version_check CHECK ((btrim((version)::text) <> ''::text))
);


--
-- Name: users; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.users (
    id bigint NOT NULL,
    dormitory_id bigint NOT NULL,
    identifier character varying(64) NOT NULL,
    email character varying(255),
    password_hash text NOT NULL,
    full_name character varying(120) NOT NULL,
    room_number character varying(20),
    role character varying(20) DEFAULT 'student'::character varying NOT NULL,
    created_at timestamp with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    is_blocked boolean DEFAULT false NOT NULL,
    blocked_at timestamp with time zone,
    blocked_by bigint,
    blocked_reason character varying(255),
    updated_at timestamp with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    CONSTRAINT chk_users_blocked_by_not_self CHECK (((blocked_by IS NULL) OR (blocked_by <> id))),
    CONSTRAINT chk_users_blocked_reason_nonempty CHECK (((blocked_reason IS NULL) OR (btrim((blocked_reason)::text) <> ''::text))),
    CONSTRAINT users_role_check CHECK (((role)::text = ANY ((ARRAY['student'::character varying, 'porter'::character varying, 'administration'::character varying, 'admin'::character varying])::text[])))
);


--
-- Name: users_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.users_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: users_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.users_id_seq OWNED BY public.users.id;


--
-- Name: dormitories id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.dormitories ALTER COLUMN id SET DEFAULT nextval('public.dormitories_id_seq'::regclass);


--
-- Name: users id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.users ALTER COLUMN id SET DEFAULT nextval('public.users_id_seq'::regclass);


--
-- Data for Name: dormitories; Type: TABLE DATA; Schema: public; Owner: -
--

COPY public.dormitories (id, code, name, campus, address, description, created_at) FROM stdin;
1	DS-1	Rumcajs	Czyżyny	ul. Skarżyńskiego 3	Siłownia • Sala bilardowa • Sala telewizyjna	2026-12-14 14:35:03.785146+00
2	DS-2	Leon	Czyżyny	ul. Skarżyńskiego 5	Siłownia • Sala bilardowa • Sala telewizyjna	2026-12-14 14:35:03.785146+00
3	DS-3	Bartek	Czyżyny	ul. Skarżyńskiego 7	Strefa chillout • Sala gier planszowych i konsol	2026-12-14 14:35:03.785146+00
4	DS-4	Balon	Czyżyny	ul. Skarżyńskiego 9	Nowoczesna pralnia automatyczna • Ping-pong • Sala wielofunkcyjna	2026-12-14 14:35:03.785146+00
\.


--
-- Data for Name: schema_migrations; Type: TABLE DATA; Schema: public; Owner: -
--

COPY public.schema_migrations (version, applied_at) FROM stdin;
0001_init_dormitories.sql	2026-12-19 12:41:32.364681+00
0002_init_users.sql	2026-12-19 12:41:32.37299+00
0003_users_blocking.sql	2026-12-19 13:08:04.464356+00
\.


--
-- Data for Name: users; Type: TABLE DATA; Schema: public; Owner: -
--

COPY public.users (id, dormitory_id, identifier, email, password_hash, full_name, room_number, role, created_at, is_blocked, blocked_at, blocked_by, blocked_reason, updated_at) FROM stdin;
2	4	portier1	portiernia.ds4@pk.edu.pl	$argon2id$v=19$m=65536,t=4,p=1$R016Lm5WMnRPL2FkMHY3NA$F9+koe6FDMPIWWyh3cdX2MUblha7sOvNlSigYDuzus0	Marek Nowak	Portiernia	porter	2026-12-14 14:35:03.789764+00	f	\N	\N	\N	2026-12-19 13:08:29.234154+00
3	1	adm1	administracja.osiedle@pk.edu.pl	$argon2id$v=19$m=65536,t=4,p=1$SW9NQVR2TFVjeG5nbnh1bA$IMHO+o4qeVTYz3grWE0jalvoIYLKJ4D/Z56v00WeWr0	Anna Kowalska	Biuro 101	administration	2026-12-14 14:35:03.789764+00	f	\N	\N	\N	2026-12-19 13:08:29.554796+00
4	4	root	admin.osiedle@pk.edu.pl	$argon2id$v=19$m=65536,t=4,p=1$TFRBcHhuNXBzWVN3MmE1dQ$PTqfejEUI+aNDzCatGVOrY7zt8Znd0YZy1SeZirO5UI	Administrator Systemu	\N	admin	2026-12-14 14:35:03.789764+00	f	\N	\N	\N	2026-12-19 13:08:29.866173+00
1	4	123456	piotr.katniak@student.pk.edu.pl	$argon2id$v=19$m=65536,t=4,p=1$TExES2lIbjJNMm5jd2lxUA$P3j2khc2a9EmnHZ7Kqyeqm9K5P8apGDR+MMyCv+8y2Y	Piotr Kątniak	330	student	2026-12-14 14:35:03.789764+00	f	\N	\N	\N	2026-12-19 13:09:15.659631+00
\.


--
-- Name: dormitories_id_seq; Type: SEQUENCE SET; Schema: public; Owner: -
--

SELECT pg_catalog.setval('public.dormitories_id_seq', 16, true);


--
-- Name: users_id_seq; Type: SEQUENCE SET; Schema: public; Owner: -
--

SELECT pg_catalog.setval('public.users_id_seq', 16, true);


--
-- Name: dormitories dormitories_code_key; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.dormitories
    ADD CONSTRAINT dormitories_code_key UNIQUE (code);


--
-- Name: dormitories dormitories_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.dormitories
    ADD CONSTRAINT dormitories_pkey PRIMARY KEY (id);


--
-- Name: schema_migrations schema_migrations_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.schema_migrations
    ADD CONSTRAINT schema_migrations_pkey PRIMARY KEY (version);


--
-- Name: users users_dormitory_id_identifier_key; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.users
    ADD CONSTRAINT users_dormitory_id_identifier_key UNIQUE (dormitory_id, identifier);


--
-- Name: users users_email_key; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.users
    ADD CONSTRAINT users_email_key UNIQUE (email);


--
-- Name: users users_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.users
    ADD CONSTRAINT users_pkey PRIMARY KEY (id);


--
-- Name: idx_users_blocked_by; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX idx_users_blocked_by ON public.users USING btree (blocked_by) WHERE (blocked_by IS NOT NULL);


--
-- Name: idx_users_dormitory_id; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX idx_users_dormitory_id ON public.users USING btree (dormitory_id);


--
-- Name: idx_users_is_blocked; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX idx_users_is_blocked ON public.users USING btree (is_blocked) WHERE (is_blocked = true);


--
-- Name: users trg_users_set_updated_at; Type: TRIGGER; Schema: public; Owner: -
--

CREATE TRIGGER trg_users_set_updated_at BEFORE UPDATE ON public.users FOR EACH ROW EXECUTE FUNCTION public.set_updated_at();


--
-- Name: users users_blocked_by_fkey; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.users
    ADD CONSTRAINT users_blocked_by_fkey FOREIGN KEY (blocked_by) REFERENCES public.users(id) ON DELETE SET NULL;


--
-- Name: users users_dormitory_id_fkey; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.users
    ADD CONSTRAINT users_dormitory_id_fkey FOREIGN KEY (dormitory_id) REFERENCES public.dormitories(id) ON DELETE RESTRICT;


--
-- PostgreSQL database dump complete
--

\unrestrict ocdWa3BjXoiOx8FYmv5MeifkE6uvq6cQasAuC8nN5nAlQ4QH6k3GGsXxkf2wL8f

