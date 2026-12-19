--
-- PostgreSQL database dump
--

\restrict XwBKwDA6rC2sHnz5R6kMdUY7nxpyv7LtK6ozINP14l9I4xe4qi1FbuYLxw3FFTJ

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
DROP INDEX IF EXISTS public.idx_users_dormitory_id;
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
\.


--
-- Data for Name: users; Type: TABLE DATA; Schema: public; Owner: -
--

COPY public.users (id, dormitory_id, identifier, email, password_hash, full_name, room_number, role, created_at) FROM stdin;
1	4	123456	piotr.katniak@student.pk.edu.pl	$2y$10$ApmfOVVotRZHCPgedwayee9jUERHOqvsfoR2w4YVXS8zbDLBqYiLm	Piotr Kątniak	330	student	2026-12-14 14:35:03.789764+00
2	4	portier1	portiernia.ds4@pk.edu.pl	$2y$10$zrGBSQuAbCtDxssmMccSRuQ2Wo0ob802psqv5nt3GA45.Y.zIwfGG	Marek Nowak	Portiernia	porter	2026-12-14 14:35:03.789764+00
3	1	adm1	administracja.osiedle@pk.edu.pl	$2y$10$dtaeiVYaVH3GkR5qfoSXfeJ/Dga/fOJIC6MkWJ0jF8uRk8VJ8aSb6	Anna Kowalska	Biuro 101	administration	2026-12-14 14:35:03.789764+00
4	4	root	admin.osiedle@pk.edu.pl	$2y$10$iQgL.c0QRnykH90Ihyjb0.3UV5sl.7qLAGiyF9HebyHi1OM5p8HKy	Administrator Systemu	\N	admin	2026-12-14 14:35:03.789764+00
\.


--
-- Name: dormitories_id_seq; Type: SEQUENCE SET; Schema: public; Owner: -
--

SELECT pg_catalog.setval('public.dormitories_id_seq', 8, true);


--
-- Name: users_id_seq; Type: SEQUENCE SET; Schema: public; Owner: -
--

SELECT pg_catalog.setval('public.users_id_seq', 8, true);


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
-- Name: idx_users_dormitory_id; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX idx_users_dormitory_id ON public.users USING btree (dormitory_id);


--
-- Name: users users_dormitory_id_fkey; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.users
    ADD CONSTRAINT users_dormitory_id_fkey FOREIGN KEY (dormitory_id) REFERENCES public.dormitories(id) ON DELETE RESTRICT;


--
-- PostgreSQL database dump complete
--

\unrestrict XwBKwDA6rC2sHnz5R6kMdUY7nxpyv7LtK6ozINP14l9I4xe4qi1FbuYLxw3FFTJ

