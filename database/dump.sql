--
-- PostgreSQL database dump
--

\restrict RCNNgM6zy431q70OfIKaV3vHai7UUfDeI2tWJzbCkUDoKy4m7UfC21y1YCXPWPl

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
ALTER TABLE IF EXISTS ONLY public.room_booking_rules DROP CONSTRAINT IF EXISTS room_booking_rules_room_id_fkey;
ALTER TABLE IF EXISTS ONLY public.room_booking_rules DROP CONSTRAINT IF EXISTS room_booking_rules_dormitory_id_fkey;
ALTER TABLE IF EXISTS ONLY public.reservations DROP CONSTRAINT IF EXISTS reservations_user_id_fkey;
ALTER TABLE IF EXISTS ONLY public.reservations DROP CONSTRAINT IF EXISTS reservations_room_id_fkey;
ALTER TABLE IF EXISTS ONLY public.reservations DROP CONSTRAINT IF EXISTS reservations_cancelled_by_fkey;
ALTER TABLE IF EXISTS ONLY public.common_rooms DROP CONSTRAINT IF EXISTS common_rooms_dormitory_id_fkey;
ALTER TABLE IF EXISTS ONLY public.auth_audit_logs DROP CONSTRAINT IF EXISTS auth_audit_logs_user_id_fkey;
ALTER TABLE IF EXISTS ONLY public.auth_audit_logs DROP CONSTRAINT IF EXISTS auth_audit_logs_dormitory_id_fkey;
ALTER TABLE IF EXISTS ONLY public.auth_audit_logs DROP CONSTRAINT IF EXISTS auth_audit_logs_actor_user_id_fkey;
DROP TRIGGER IF EXISTS trg_users_set_updated_at ON public.users;
DROP TRIGGER IF EXISTS trg_room_booking_rules_set_updated_at ON public.room_booking_rules;
DROP TRIGGER IF EXISTS trg_reservations_set_updated_at ON public.reservations;
DROP TRIGGER IF EXISTS trg_common_rooms_set_updated_at ON public.common_rooms;
DROP INDEX IF EXISTS public.uq_room_booking_rules_room_key;
DROP INDEX IF EXISTS public.uq_room_booking_rules_cat_dorm_key;
DROP INDEX IF EXISTS public.idx_users_password_reset_token_hash;
DROP INDEX IF EXISTS public.idx_users_magic_login_token_hash;
DROP INDEX IF EXISTS public.idx_users_is_blocked;
DROP INDEX IF EXISTS public.idx_users_email_verification_token_hash;
DROP INDEX IF EXISTS public.idx_users_dormitory_id;
DROP INDEX IF EXISTS public.idx_users_blocked_by;
DROP INDEX IF EXISTS public.idx_room_booking_rules_active;
DROP INDEX IF EXISTS public.idx_reservations_user_status;
DROP INDEX IF EXISTS public.idx_reservations_room_time;
DROP INDEX IF EXISTS public.idx_reservations_cron_reminder;
DROP INDEX IF EXISTS public.idx_cron_runs_job_started;
DROP INDEX IF EXISTS public.idx_common_rooms_dormitory_category;
DROP INDEX IF EXISTS public.idx_common_rooms_active_status;
DROP INDEX IF EXISTS public.idx_auth_audit_logs_user_created;
DROP INDEX IF EXISTS public.idx_auth_audit_logs_ip_window;
DROP INDEX IF EXISTS public.idx_auth_audit_logs_event_created;
DROP INDEX IF EXISTS public.idx_auth_audit_logs_account_window;
ALTER TABLE IF EXISTS ONLY public.users DROP CONSTRAINT IF EXISTS users_pkey;
ALTER TABLE IF EXISTS ONLY public.users DROP CONSTRAINT IF EXISTS users_email_key;
ALTER TABLE IF EXISTS ONLY public.users DROP CONSTRAINT IF EXISTS users_dormitory_id_identifier_key;
ALTER TABLE IF EXISTS ONLY public.schema_migrations DROP CONSTRAINT IF EXISTS schema_migrations_pkey;
ALTER TABLE IF EXISTS ONLY public.room_booking_rules DROP CONSTRAINT IF EXISTS room_booking_rules_pkey;
ALTER TABLE IF EXISTS ONLY public.reservations DROP CONSTRAINT IF EXISTS reservations_pkey;
ALTER TABLE IF EXISTS ONLY public.reservations DROP CONSTRAINT IF EXISTS excl_reservations_no_overlap;
ALTER TABLE IF EXISTS ONLY public.dormitories DROP CONSTRAINT IF EXISTS dormitories_pkey;
ALTER TABLE IF EXISTS ONLY public.dormitories DROP CONSTRAINT IF EXISTS dormitories_code_key;
ALTER TABLE IF EXISTS ONLY public.cron_runs DROP CONSTRAINT IF EXISTS cron_runs_pkey;
ALTER TABLE IF EXISTS ONLY public.common_rooms DROP CONSTRAINT IF EXISTS common_rooms_pkey;
ALTER TABLE IF EXISTS ONLY public.common_rooms DROP CONSTRAINT IF EXISTS common_rooms_code_key;
ALTER TABLE IF EXISTS ONLY public.auth_audit_logs DROP CONSTRAINT IF EXISTS auth_audit_logs_pkey;
ALTER TABLE IF EXISTS public.users ALTER COLUMN id DROP DEFAULT;
ALTER TABLE IF EXISTS public.room_booking_rules ALTER COLUMN id DROP DEFAULT;
ALTER TABLE IF EXISTS public.reservations ALTER COLUMN id DROP DEFAULT;
ALTER TABLE IF EXISTS public.dormitories ALTER COLUMN id DROP DEFAULT;
ALTER TABLE IF EXISTS public.cron_runs ALTER COLUMN id DROP DEFAULT;
ALTER TABLE IF EXISTS public.common_rooms ALTER COLUMN id DROP DEFAULT;
ALTER TABLE IF EXISTS public.auth_audit_logs ALTER COLUMN id DROP DEFAULT;
DROP VIEW IF EXISTS public.v_active_reservations;
DROP SEQUENCE IF EXISTS public.users_id_seq;
DROP TABLE IF EXISTS public.users;
DROP TABLE IF EXISTS public.schema_migrations;
DROP SEQUENCE IF EXISTS public.room_booking_rules_id_seq;
DROP TABLE IF EXISTS public.room_booking_rules;
DROP SEQUENCE IF EXISTS public.reservations_id_seq;
DROP TABLE IF EXISTS public.reservations;
DROP SEQUENCE IF EXISTS public.dormitories_id_seq;
DROP TABLE IF EXISTS public.dormitories;
DROP SEQUENCE IF EXISTS public.cron_runs_id_seq;
DROP TABLE IF EXISTS public.cron_runs;
DROP SEQUENCE IF EXISTS public.common_rooms_id_seq;
DROP TABLE IF EXISTS public.common_rooms;
DROP SEQUENCE IF EXISTS public.auth_audit_logs_id_seq;
DROP TABLE IF EXISTS public.auth_audit_logs;
DROP FUNCTION IF EXISTS public.set_updated_at();
DROP EXTENSION IF EXISTS btree_gist;
--
-- Name: btree_gist; Type: EXTENSION; Schema: -; Owner: -
--

CREATE EXTENSION IF NOT EXISTS btree_gist WITH SCHEMA public;


--
-- Name: EXTENSION btree_gist; Type: COMMENT; Schema: -; Owner: -
--

COMMENT ON EXTENSION btree_gist IS 'support for indexing common datatypes in GiST';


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
-- Name: auth_audit_logs; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.auth_audit_logs (
    id bigint NOT NULL,
    user_id bigint,
    actor_user_id bigint,
    dormitory_id bigint,
    event_type character varying(40) NOT NULL,
    identifier_attempted character varying(64),
    ip_address character varying(45) NOT NULL,
    user_agent character varying(255) DEFAULT ''::character varying NOT NULL,
    details character varying(255) DEFAULT ''::character varying NOT NULL,
    created_at timestamp with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    CONSTRAINT auth_audit_logs_identifier_attempted_check CHECK (((identifier_attempted IS NULL) OR (btrim((identifier_attempted)::text) <> ''::text))),
    CONSTRAINT auth_audit_logs_ip_address_check CHECK ((btrim((ip_address)::text) <> ''::text)),
    CONSTRAINT chk_auth_audit_logs_event_type CHECK (((event_type)::text = ANY ((ARRAY['login_success'::character varying, 'login_failed'::character varying, 'login_blocked'::character varying, 'login_unverified'::character varying, 'login_rate_limited'::character varying, 'login_input_rejected'::character varying, 'logout'::character varying, 'password_reset_requested'::character varying, 'password_reset_completed'::character varying, 'magic_login_requested'::character varying, 'magic_login_completed'::character varying, 'password_changed'::character varying, 'account_self_deleted'::character varying, 'profile_reauth_failed'::character varying, 'admin_user_blocked'::character varying, 'admin_user_unblocked'::character varying, 'admin_user_role_changed'::character varying, 'admin_user_deleted'::character varying])::text[])))
);


--
-- Name: auth_audit_logs_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.auth_audit_logs_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: auth_audit_logs_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.auth_audit_logs_id_seq OWNED BY public.auth_audit_logs.id;


--
-- Name: common_rooms; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.common_rooms (
    id bigint NOT NULL,
    dormitory_id bigint NOT NULL,
    code character varying(64) NOT NULL,
    room_number character varying(24) NOT NULL,
    name character varying(120) NOT NULL,
    category character varying(32) NOT NULL,
    location character varying(120) DEFAULT ''::character varying NOT NULL,
    description text DEFAULT ''::text NOT NULL,
    capacity integer DEFAULT 1 NOT NULL,
    slot_minutes integer DEFAULT 120 NOT NULL,
    availability_status character varying(24) DEFAULT 'available'::character varying NOT NULL,
    is_active boolean DEFAULT true NOT NULL,
    photo_path character varying(255),
    created_at timestamp with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    updated_at timestamp with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    CONSTRAINT chk_common_rooms_code_nonempty CHECK ((btrim((code)::text) <> ''::text)),
    CONSTRAINT chk_common_rooms_name_nonempty CHECK ((btrim((name)::text) <> ''::text)),
    CONSTRAINT common_rooms_availability_status_check CHECK (((availability_status)::text = ANY ((ARRAY['available'::character varying, 'maintenance'::character varying])::text[]))),
    CONSTRAINT common_rooms_capacity_check CHECK ((capacity > 0)),
    CONSTRAINT common_rooms_category_check CHECK (((category)::text = ANY ((ARRAY['laundry'::character varying, 'billiards'::character varying, 'tabletennis'::character varying, 'cinema'::character varying, 'boardgames'::character varying, 'chillout'::character varying, 'study'::character varying, 'other'::character varying])::text[]))),
    CONSTRAINT common_rooms_slot_minutes_check CHECK ((slot_minutes = ANY (ARRAY[30, 60, 90, 120, 180, 240])))
);


--
-- Name: common_rooms_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.common_rooms_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: common_rooms_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.common_rooms_id_seq OWNED BY public.common_rooms.id;


--
-- Name: cron_runs; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.cron_runs (
    id bigint NOT NULL,
    job_name character varying(80) NOT NULL,
    started_at timestamp with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    finished_at timestamp with time zone,
    status character varying(20) DEFAULT 'running'::character varying NOT NULL,
    expired_count integer DEFAULT 0 NOT NULL,
    reminders_sent integer DEFAULT 0 NOT NULL,
    error_summary character varying(1000) DEFAULT ''::character varying NOT NULL,
    CONSTRAINT chk_cron_runs_finished_after_start CHECK (((finished_at IS NULL) OR (finished_at >= started_at))),
    CONSTRAINT cron_runs_expired_count_check CHECK ((expired_count >= 0)),
    CONSTRAINT cron_runs_reminders_sent_check CHECK ((reminders_sent >= 0)),
    CONSTRAINT cron_runs_status_check CHECK (((status)::text = ANY ((ARRAY['running'::character varying, 'success'::character varying, 'partial'::character varying, 'failed'::character varying])::text[])))
);


--
-- Name: cron_runs_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.cron_runs_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: cron_runs_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.cron_runs_id_seq OWNED BY public.cron_runs.id;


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
-- Name: reservations; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.reservations (
    id bigint NOT NULL,
    room_id bigint NOT NULL,
    user_id bigint NOT NULL,
    starts_at timestamp with time zone NOT NULL,
    ends_at timestamp with time zone NOT NULL,
    status character varying(20) DEFAULT 'confirmed'::character varying NOT NULL,
    key_pin character varying(16),
    notes character varying(500) DEFAULT ''::character varying NOT NULL,
    cancelled_at timestamp with time zone,
    cancelled_by bigint,
    reminder_sent_at timestamp with time zone,
    created_at timestamp with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    updated_at timestamp with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    CONSTRAINT chk_reservations_time_range CHECK ((ends_at > starts_at)),
    CONSTRAINT reservations_status_check CHECK (((status)::text = ANY ((ARRAY['confirmed'::character varying, 'cancelled'::character varying, 'expired'::character varying, 'completed'::character varying])::text[])))
);


--
-- Name: reservations_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.reservations_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: reservations_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.reservations_id_seq OWNED BY public.reservations.id;


--
-- Name: room_booking_rules; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.room_booking_rules (
    id bigint NOT NULL,
    dormitory_id bigint,
    room_id bigint,
    category character varying(32),
    rule_key character varying(64) NOT NULL,
    rule_value character varying(64) NOT NULL,
    description character varying(255) DEFAULT ''::character varying NOT NULL,
    is_active boolean DEFAULT true NOT NULL,
    created_at timestamp with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    updated_at timestamp with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    CONSTRAINT chk_room_booking_rules_scope CHECK ((NOT ((room_id IS NOT NULL) AND (category IS NOT NULL)))),
    CONSTRAINT room_booking_rules_category_check CHECK (((category IS NULL) OR ((category)::text = ANY ((ARRAY['laundry'::character varying, 'billiards'::character varying, 'tabletennis'::character varying, 'cinema'::character varying, 'boardgames'::character varying, 'chillout'::character varying, 'study'::character varying, 'other'::character varying])::text[])))),
    CONSTRAINT room_booking_rules_rule_key_check CHECK (((rule_key)::text = ANY ((ARRAY['max_duration_hours'::character varying, 'max_daily_hours'::character varying, 'max_weekly_bookings'::character varying, 'min_advance_minutes'::character varying, 'max_advance_days'::character varying, 'restrict_to_resident_dormitory'::character varying])::text[]))),
    CONSTRAINT room_booking_rules_rule_value_check CHECK ((btrim((rule_value)::text) <> ''::text))
);


--
-- Name: room_booking_rules_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.room_booking_rules_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: room_booking_rules_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.room_booking_rules_id_seq OWNED BY public.room_booking_rules.id;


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
    email_verified_at timestamp with time zone,
    email_verification_token_hash character varying(64),
    email_verification_expires_at timestamp with time zone,
    password_reset_token_hash character varying(64),
    password_reset_expires_at timestamp with time zone,
    magic_login_token_hash character varying(64),
    magic_login_expires_at timestamp with time zone,
    session_version integer DEFAULT 1 NOT NULL,
    CONSTRAINT chk_users_blocked_by_not_self CHECK (((blocked_by IS NULL) OR (blocked_by <> id))),
    CONSTRAINT chk_users_blocked_reason_nonempty CHECK (((blocked_reason IS NULL) OR (btrim((blocked_reason)::text) <> ''::text))),
    CONSTRAINT chk_users_magic_login_token_hash_format CHECK (((magic_login_token_hash IS NULL) OR ((magic_login_token_hash)::text ~ '^[a-f0-9]{64}$'::text))),
    CONSTRAINT chk_users_magic_login_token_pair CHECK ((((magic_login_token_hash IS NULL) AND (magic_login_expires_at IS NULL)) OR ((magic_login_token_hash IS NOT NULL) AND (magic_login_expires_at IS NOT NULL)))),
    CONSTRAINT chk_users_password_reset_token_hash_format CHECK (((password_reset_token_hash IS NULL) OR ((password_reset_token_hash)::text ~ '^[a-f0-9]{64}$'::text))),
    CONSTRAINT chk_users_password_reset_token_pair CHECK ((((password_reset_token_hash IS NULL) AND (password_reset_expires_at IS NULL)) OR ((password_reset_token_hash IS NOT NULL) AND (password_reset_expires_at IS NOT NULL)))),
    CONSTRAINT chk_users_session_version_positive CHECK ((session_version >= 1)),
    CONSTRAINT chk_users_verification_token_hash_format CHECK (((email_verification_token_hash IS NULL) OR ((email_verification_token_hash)::text ~ '^[a-f0-9]{64}$'::text))),
    CONSTRAINT chk_users_verification_token_pair CHECK ((((email_verification_token_hash IS NULL) AND (email_verification_expires_at IS NULL)) OR ((email_verification_token_hash IS NOT NULL) AND (email_verification_expires_at IS NOT NULL)))),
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
-- Name: v_active_reservations; Type: VIEW; Schema: public; Owner: -
--

CREATE VIEW public.v_active_reservations AS
 SELECT r.id,
    r.room_id,
    cr.code AS room_code,
    cr.room_number,
    cr.name AS room_name,
    cr.category AS room_category,
    cr.dormitory_id,
    d.code AS dormitory_code,
    d.name AS dormitory_name,
    r.user_id,
    u.identifier AS user_identifier,
    u.full_name AS user_full_name,
    u.room_number AS user_room_number,
    u.email AS user_email,
    r.starts_at,
    r.ends_at,
    r.status,
    r.key_pin,
    r.reminder_sent_at,
    r.created_at
   FROM (((public.reservations r
     JOIN public.common_rooms cr ON ((cr.id = r.room_id)))
     JOIN public.dormitories d ON ((d.id = cr.dormitory_id)))
     JOIN public.users u ON ((u.id = r.user_id)))
  WHERE ((r.status)::text = 'confirmed'::text);


--
-- Name: auth_audit_logs id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.auth_audit_logs ALTER COLUMN id SET DEFAULT nextval('public.auth_audit_logs_id_seq'::regclass);


--
-- Name: common_rooms id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.common_rooms ALTER COLUMN id SET DEFAULT nextval('public.common_rooms_id_seq'::regclass);


--
-- Name: cron_runs id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.cron_runs ALTER COLUMN id SET DEFAULT nextval('public.cron_runs_id_seq'::regclass);


--
-- Name: dormitories id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.dormitories ALTER COLUMN id SET DEFAULT nextval('public.dormitories_id_seq'::regclass);


--
-- Name: reservations id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.reservations ALTER COLUMN id SET DEFAULT nextval('public.reservations_id_seq'::regclass);


--
-- Name: room_booking_rules id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.room_booking_rules ALTER COLUMN id SET DEFAULT nextval('public.room_booking_rules_id_seq'::regclass);


--
-- Name: users id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.users ALTER COLUMN id SET DEFAULT nextval('public.users_id_seq'::regclass);


--
-- Data for Name: auth_audit_logs; Type: TABLE DATA; Schema: public; Owner: -
--

COPY public.auth_audit_logs (id, user_id, actor_user_id, dormitory_id, event_type, identifier_attempted, ip_address, user_agent, details, created_at) FROM stdin;
166	1	\N	4	login_success	123456	172.18.0.1	Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/159.0.0.0 Safari/537.36 OPR/142.0.0.0		2026-12-29 14:40:43.504425+00
167	1	\N	4	logout	123456	172.18.0.1	Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/159.0.0.0 Safari/537.36 OPR/142.0.0.0		2026-12-29 15:30:07.169281+00
168	\N	\N	1	login_failed	admin1	172.18.0.1	Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/159.0.0.0 Safari/537.36 OPR/142.0.0.0	reason=invalid_credentials	2026-12-29 15:30:21.308873+00
169	3	\N	1	login_success	adm1	172.18.0.1	Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/159.0.0.0 Safari/537.36 OPR/142.0.0.0		2026-12-29 15:30:48.177453+00
170	3	\N	1	logout	adm1	172.18.0.1	Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/159.0.0.0 Safari/537.36 OPR/142.0.0.0		2026-12-29 15:31:17.684458+00
171	3	\N	1	login_success	adm1	172.18.0.1	Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/159.0.0.0 Safari/537.36 OPR/142.0.0.0		2026-12-29 15:34:24.938696+00
172	1	\N	4	login_success	123456	172.18.0.1	Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/159.0.0.0 Safari/537.36		2026-12-29 15:37:46.589235+00
173	1	\N	4	login_success	123456	172.18.0.1	Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/159.0.0.0 Safari/537.36		2026-12-29 16:07:53.756602+00
85	1	\N	4	login_success	123456	172.18.0.1	node		2026-12-29 13:13:56.870189+00
86	1	\N	4	logout	123456	172.18.0.1	node		2026-12-29 13:13:57.110297+00
174	1	\N	4	login_success	123456	172.18.0.1	node		2026-12-30 11:51:31.458847+00
175	1	\N	4	login_success	123456	172.18.0.1	node		2026-12-30 11:51:31.870695+00
176	1	\N	4	login_success	123456	172.18.0.1	node		2026-12-30 11:51:49.033828+00
177	1	\N	4	login_success	123456	172.18.0.1	node		2026-12-30 11:51:49.318043+00
178	1	1	4	password_changed	123456	172.18.0.1	node	source=profile_settings	2026-12-30 11:51:50.98526+00
179	1	\N	4	login_success	123456	172.18.0.1	node		2026-12-30 11:51:51.434448+00
180	1	1	4	password_changed	123456	172.18.0.1	node	source=profile_settings	2026-12-30 11:51:51.922805+00
181	1	\N	4	login_success	123456	172.18.0.1	node		2026-12-30 11:51:52.214689+00
195	4	\N	4	login_success	root	172.18.0.5			2026-12-30 12:07:41.489622+00
202	4	\N	4	login_success	root	172.18.0.5			2026-12-30 12:08:29.679516+00
207	1	\N	4	login_success	123456	172.18.0.1	curl/8.22.0		2026-12-30 12:15:24.913158+00
208	1	\N	4	login_success	123456	172.18.0.1	curl/8.22.0		2026-12-30 12:16:04.311278+00
\.


--
-- Data for Name: common_rooms; Type: TABLE DATA; Schema: public; Owner: -
--

COPY public.common_rooms (id, dormitory_id, code, room_number, name, category, location, description, capacity, slot_minutes, availability_status, is_active, photo_path, created_at, updated_at) FROM stdin;
1	4	ds4-tabletennis	0.14	Sala do tenisa stołowego (Ping-Pong)	tabletennis	Parter (skrzydło B)	Profesjonalny stół do tenisa stołowego, komplet rakietek i piłeczek dostępny na portierni.	8	120	available	t	/img/room-tabletennis.jpg	2026-12-29 12:31:37.833651+00	2026-12-29 12:31:37.833651+00
2	4	ds4-study	1.12	Sala cichej nauki	study	I piętro	Przestrzeń do cichej nauki indywidualnej z gniazdkami zasilania i szybkim Wi-Fi.	12	120	available	t	/img/room-coworking.jpg	2026-12-29 12:31:37.833651+00	2026-12-29 12:31:37.833651+00
3	2	ds2-billiards	008	Sala bilardowa	billiards	Parter	Dwa pełnowymiarowe stoły bilardowe, kije i komplet bil.	10	120	available	t	/img/room-billiards.jpg	2026-12-29 12:31:37.833651+00	2026-12-29 12:31:37.833651+00
4	3	ds3-boardgames	102	Sala gier planszowych	boardgames	I piętro	Duże stoły do gier planszowych oraz biblioteczka tytułów integracyjnych.	12	120	available	t	/img/room-boardgames.jpg	2026-12-29 12:31:37.833651+00	2026-12-29 12:31:37.833651+00
5	1	ds1-cinema	0.11	Sala kinowa i TV	cinema	Parter	Projektor 4K, nagłośnienie oraz wygodne fotele do seansów filmowych.	16	120	available	t	/img/room-cinema.jpg	2026-12-29 12:31:37.833651+00	2026-12-29 12:31:37.833651+00
6	1	ds1-study	2.04	Sala cichej nauki	study	II piętro	Cicha przestrzeń coworkingowa z biurkami do pracy grupowej i indywidualnej.	14	120	available	t	/img/room-coworking.jpg	2026-12-29 12:31:37.833651+00	2026-12-29 12:31:37.833651+00
7	2	ds2-chillout	1.08	Strefa chillout	chillout	I piętro	Strefa relaksu z pufami, telewizorem i konsolą.	10	120	available	t	/img/room-cinema.jpg	2026-12-29 12:31:37.833651+00	2026-12-29 12:31:37.833651+00
8	1	ds1-laundry-1	-1.01	Pralnia automatyczna nr 1 (DS-1 Rumcajs)	laundry	Przyziemie	Pralnia wyposażona w pralki i suszarki automatyczne na żetony lub kartę.	4	120	available	t	/img/room-laundry.jpg	2026-12-29 12:31:37.833651+00	2026-12-29 12:31:37.833651+00
9	2	ds2-laundry-1	-1.01	Pralnia automatyczna nr 1 (DS-2 Leon)	laundry	Przyziemie	Pralnia wyposażona w pralki i suszarki automatyczne na żetony lub kartę.	4	120	available	t	/img/room-laundry.jpg	2026-12-29 12:31:37.833651+00	2026-12-29 12:31:37.833651+00
10	3	ds3-laundry-1	-1.01	Pralnia automatyczna nr 1 (DS-3 Bartek)	laundry	Przyziemie	Pralnia wyposażona w pralki i suszarki automatyczne na żetony lub kartę.	4	120	available	t	/img/room-laundry.jpg	2026-12-29 12:31:37.833651+00	2026-12-29 12:31:37.833651+00
11	4	ds4-laundry-1	-1.01	Pralnia automatyczna nr 1 (DS-4 Balon)	laundry	Przyziemie	Pralnia wyposażona w pralki i suszarki automatyczne na żetony lub kartę.	4	120	available	t	/img/room-laundry.jpg	2026-12-29 12:31:37.833651+00	2026-12-29 12:31:37.833651+00
12	1	ds1-laundry-2	-1.02	Pralnia automatyczna nr 2 (DS-1 Rumcajs)	laundry	Przyziemie	Pralnia wyposażona w pralki i suszarki automatyczne na żetony lub kartę.	4	120	available	t	/img/room-laundry.jpg	2026-12-29 12:31:37.833651+00	2026-12-29 12:31:37.833651+00
13	2	ds2-laundry-2	-1.02	Pralnia automatyczna nr 2 (DS-2 Leon)	laundry	Przyziemie	Pralnia wyposażona w pralki i suszarki automatyczne na żetony lub kartę.	4	120	available	t	/img/room-laundry.jpg	2026-12-29 12:31:37.833651+00	2026-12-29 12:31:37.833651+00
14	3	ds3-laundry-2	-1.02	Pralnia automatyczna nr 2 (DS-3 Bartek)	laundry	Przyziemie	Pralnia wyposażona w pralki i suszarki automatyczne na żetony lub kartę.	4	120	available	t	/img/room-laundry.jpg	2026-12-29 12:31:37.833651+00	2026-12-29 12:31:37.833651+00
15	4	ds4-laundry-2	-1.02	Pralnia automatyczna nr 2 (DS-4 Balon)	laundry	Przyziemie	Pralnia wyposażona w pralki i suszarki automatyczne na żetony lub kartę.	4	120	maintenance	t	/img/room-laundry.jpg	2026-12-29 12:31:37.833651+00	2026-12-29 12:31:37.833651+00
16	1	ds1-laundry-3	-1.03	Pralnia automatyczna nr 3 (DS-1 Rumcajs)	laundry	Przyziemie	Pralnia wyposażona w pralki i suszarki automatyczne na żetony lub kartę.	4	120	available	t	/img/room-laundry.jpg	2026-12-29 12:31:37.833651+00	2026-12-29 12:31:37.833651+00
17	2	ds2-laundry-3	-1.03	Pralnia automatyczna nr 3 (DS-2 Leon)	laundry	Przyziemie	Pralnia wyposażona w pralki i suszarki automatyczne na żetony lub kartę.	4	120	maintenance	t	/img/room-laundry.jpg	2026-12-29 12:31:37.833651+00	2026-12-29 12:31:37.833651+00
18	3	ds3-laundry-3	-1.03	Pralnia automatyczna nr 3 (DS-3 Bartek)	laundry	Przyziemie	Pralnia wyposażona w pralki i suszarki automatyczne na żetony lub kartę.	4	120	available	t	/img/room-laundry.jpg	2026-12-29 12:31:37.833651+00	2026-12-29 12:31:37.833651+00
19	4	ds4-laundry-3	-1.03	Pralnia automatyczna nr 3 (DS-4 Balon)	laundry	Przyziemie	Pralnia wyposażona w pralki i suszarki automatyczne na żetony lub kartę.	4	120	available	t	/img/room-laundry.jpg	2026-12-29 12:31:37.833651+00	2026-12-29 12:31:37.833651+00
20	1	ds1-laundry-4	-1.04	Pralnia automatyczna nr 4 (DS-1 Rumcajs)	laundry	Przyziemie	Pralnia wyposażona w pralki i suszarki automatyczne na żetony lub kartę.	4	120	available	t	/img/room-laundry.jpg	2026-12-29 12:31:37.833651+00	2026-12-29 12:31:37.833651+00
21	2	ds2-laundry-4	-1.04	Pralnia automatyczna nr 4 (DS-2 Leon)	laundry	Przyziemie	Pralnia wyposażona w pralki i suszarki automatyczne na żetony lub kartę.	4	120	available	t	/img/room-laundry.jpg	2026-12-29 12:31:37.833651+00	2026-12-29 12:31:37.833651+00
22	3	ds3-laundry-4	-1.04	Pralnia automatyczna nr 4 (DS-3 Bartek)	laundry	Przyziemie	Pralnia wyposażona w pralki i suszarki automatyczne na żetony lub kartę.	4	120	available	t	/img/room-laundry.jpg	2026-12-29 12:31:37.833651+00	2026-12-29 12:31:37.833651+00
23	4	ds4-laundry-4	-1.04	Pralnia automatyczna nr 4 (DS-4 Balon)	laundry	Przyziemie	Pralnia wyposażona w pralki i suszarki automatyczne na żetony lub kartę.	4	120	available	t	/img/room-laundry.jpg	2026-12-29 12:31:37.833651+00	2026-12-29 12:31:37.833651+00
24	1	ds1-laundry-5	-1.05	Pralnia automatyczna nr 5 (DS-1 Rumcajs)	laundry	Przyziemie	Pralnia wyposażona w pralki i suszarki automatyczne na żetony lub kartę.	4	120	available	t	/img/room-laundry.jpg	2026-12-29 12:31:37.833651+00	2026-12-29 12:31:37.833651+00
25	2	ds2-laundry-5	-1.05	Pralnia automatyczna nr 5 (DS-2 Leon)	laundry	Przyziemie	Pralnia wyposażona w pralki i suszarki automatyczne na żetony lub kartę.	4	120	available	t	/img/room-laundry.jpg	2026-12-29 12:31:37.833651+00	2026-12-29 12:31:37.833651+00
26	3	ds3-laundry-5	-1.05	Pralnia automatyczna nr 5 (DS-3 Bartek)	laundry	Przyziemie	Pralnia wyposażona w pralki i suszarki automatyczne na żetony lub kartę.	4	120	maintenance	t	/img/room-laundry.jpg	2026-12-29 12:31:37.833651+00	2026-12-29 12:31:37.833651+00
27	4	ds4-laundry-5	-1.05	Pralnia automatyczna nr 5 (DS-4 Balon)	laundry	Przyziemie	Pralnia wyposażona w pralki i suszarki automatyczne na żetony lub kartę.	4	120	available	t	/img/room-laundry.jpg	2026-12-29 12:31:37.833651+00	2026-12-29 12:31:37.833651+00
28	1	ds1-laundry-6	-1.06	Pralnia automatyczna nr 6 (DS-1 Rumcajs)	laundry	Przyziemie	Pralnia wyposażona w pralki i suszarki automatyczne na żetony lub kartę.	4	120	available	t	/img/room-laundry.jpg	2026-12-29 12:31:37.833651+00	2026-12-29 12:31:37.833651+00
29	2	ds2-laundry-6	-1.06	Pralnia automatyczna nr 6 (DS-2 Leon)	laundry	Przyziemie	Pralnia wyposażona w pralki i suszarki automatyczne na żetony lub kartę.	4	120	available	t	/img/room-laundry.jpg	2026-12-29 12:31:37.833651+00	2026-12-29 12:31:37.833651+00
30	3	ds3-laundry-6	-1.06	Pralnia automatyczna nr 6 (DS-3 Bartek)	laundry	Przyziemie	Pralnia wyposażona w pralki i suszarki automatyczne na żetony lub kartę.	4	120	available	t	/img/room-laundry.jpg	2026-12-29 12:31:37.833651+00	2026-12-29 12:31:37.833651+00
31	4	ds4-laundry-6	-1.06	Pralnia automatyczna nr 6 (DS-4 Balon)	laundry	Przyziemie	Pralnia wyposażona w pralki i suszarki automatyczne na żetony lub kartę.	4	120	available	t	/img/room-laundry.jpg	2026-12-29 12:31:37.833651+00	2026-12-29 12:31:37.833651+00
32	1	ds1-laundry-7	-1.07	Pralnia automatyczna nr 7 (DS-1 Rumcajs)	laundry	Przyziemie	Pralnia wyposażona w pralki i suszarki automatyczne na żetony lub kartę.	4	120	available	t	/img/room-laundry.jpg	2026-12-29 12:31:37.833651+00	2026-12-29 12:31:37.833651+00
33	2	ds2-laundry-7	-1.07	Pralnia automatyczna nr 7 (DS-2 Leon)	laundry	Przyziemie	Pralnia wyposażona w pralki i suszarki automatyczne na żetony lub kartę.	4	120	available	t	/img/room-laundry.jpg	2026-12-29 12:31:37.833651+00	2026-12-29 12:31:37.833651+00
34	3	ds3-laundry-7	-1.07	Pralnia automatyczna nr 7 (DS-3 Bartek)	laundry	Przyziemie	Pralnia wyposażona w pralki i suszarki automatyczne na żetony lub kartę.	4	120	available	t	/img/room-laundry.jpg	2026-12-29 12:31:37.833651+00	2026-12-29 12:31:37.833651+00
35	4	ds4-laundry-7	-1.07	Pralnia automatyczna nr 7 (DS-4 Balon)	laundry	Przyziemie	Pralnia wyposażona w pralki i suszarki automatyczne na żetony lub kartę.	4	120	available	t	/img/room-laundry.jpg	2026-12-29 12:31:37.833651+00	2026-12-29 12:31:37.833651+00
36	1	ds1-laundry-8	-1.08	Pralnia automatyczna nr 8 (DS-1 Rumcajs)	laundry	Przyziemie	Pralnia wyposażona w pralki i suszarki automatyczne na żetony lub kartę.	4	120	available	t	/img/room-laundry.jpg	2026-12-29 12:31:37.833651+00	2026-12-29 12:31:37.833651+00
37	2	ds2-laundry-8	-1.08	Pralnia automatyczna nr 8 (DS-2 Leon)	laundry	Przyziemie	Pralnia wyposażona w pralki i suszarki automatyczne na żetony lub kartę.	4	120	available	t	/img/room-laundry.jpg	2026-12-29 12:31:37.833651+00	2026-12-29 12:31:37.833651+00
38	3	ds3-laundry-8	-1.08	Pralnia automatyczna nr 8 (DS-3 Bartek)	laundry	Przyziemie	Pralnia wyposażona w pralki i suszarki automatyczne na żetony lub kartę.	4	120	available	t	/img/room-laundry.jpg	2026-12-29 12:31:37.833651+00	2026-12-29 12:31:37.833651+00
39	4	ds4-laundry-8	-1.08	Pralnia automatyczna nr 8 (DS-4 Balon)	laundry	Przyziemie	Pralnia wyposażona w pralki i suszarki automatyczne na żetony lub kartę.	4	120	available	t	/img/room-laundry.jpg	2026-12-29 12:31:37.833651+00	2026-12-29 12:31:37.833651+00
40	1	ds1-laundry-9	-1.09	Pralnia automatyczna nr 9 (DS-1 Rumcajs)	laundry	Przyziemie	Pralnia wyposażona w pralki i suszarki automatyczne na żetony lub kartę.	4	120	available	t	/img/room-laundry.jpg	2026-12-29 12:31:37.833651+00	2026-12-29 12:31:37.833651+00
41	2	ds2-laundry-9	-1.09	Pralnia automatyczna nr 9 (DS-2 Leon)	laundry	Przyziemie	Pralnia wyposażona w pralki i suszarki automatyczne na żetony lub kartę.	4	120	available	t	/img/room-laundry.jpg	2026-12-29 12:31:37.833651+00	2026-12-29 12:31:37.833651+00
42	3	ds3-laundry-9	-1.09	Pralnia automatyczna nr 9 (DS-3 Bartek)	laundry	Przyziemie	Pralnia wyposażona w pralki i suszarki automatyczne na żetony lub kartę.	4	120	available	t	/img/room-laundry.jpg	2026-12-29 12:31:37.833651+00	2026-12-29 12:31:37.833651+00
43	4	ds4-laundry-9	-1.09	Pralnia automatyczna nr 9 (DS-4 Balon)	laundry	Przyziemie	Pralnia wyposażona w pralki i suszarki automatyczne na żetony lub kartę.	4	120	available	t	/img/room-laundry.jpg	2026-12-29 12:31:37.833651+00	2026-12-29 12:31:37.833651+00
44	1	ds1-laundry-10	-1.10	Pralnia automatyczna nr 10 (DS-1 Rumcajs)	laundry	Przyziemie	Pralnia wyposażona w pralki i suszarki automatyczne na żetony lub kartę.	4	120	available	t	/img/room-laundry.jpg	2026-12-29 12:31:37.833651+00	2026-12-29 12:31:37.833651+00
45	2	ds2-laundry-10	-1.10	Pralnia automatyczna nr 10 (DS-2 Leon)	laundry	Przyziemie	Pralnia wyposażona w pralki i suszarki automatyczne na żetony lub kartę.	4	120	available	t	/img/room-laundry.jpg	2026-12-29 12:31:37.833651+00	2026-12-29 12:31:37.833651+00
46	3	ds3-laundry-10	-1.10	Pralnia automatyczna nr 10 (DS-3 Bartek)	laundry	Przyziemie	Pralnia wyposażona w pralki i suszarki automatyczne na żetony lub kartę.	4	120	available	t	/img/room-laundry.jpg	2026-12-29 12:31:37.833651+00	2026-12-29 12:31:37.833651+00
47	4	ds4-laundry-10	-1.10	Pralnia automatyczna nr 10 (DS-4 Balon)	laundry	Przyziemie	Pralnia wyposażona w pralki i suszarki automatyczne na żetony lub kartę.	4	120	available	t	/img/room-laundry.jpg	2026-12-29 12:31:37.833651+00	2026-12-29 12:31:37.833651+00
\.


--
-- Data for Name: cron_runs; Type: TABLE DATA; Schema: public; Owner: -
--

COPY public.cron_runs (id, job_name, started_at, finished_at, status, expired_count, reminders_sent, error_summary) FROM stdin;
1	reservations	2026-12-29 11:55:00.954438+00	2026-12-29 11:55:00.971095+00	success	0	0	
2	reservations	2026-12-29 12:00:01.019811+00	2026-12-29 12:00:01.03819+00	success	0	0	
3	reservations	2026-12-29 12:05:00.982702+00	2026-12-29 12:05:01.002159+00	success	0	0	
4	reservations	2026-12-29 12:10:00.983114+00	2026-12-29 12:10:01.001918+00	success	0	0	
5	reservations	2026-12-29 12:15:01.002804+00	2026-12-29 12:15:01.022611+00	success	0	0	
6	reservations	2026-12-29 12:20:01.008501+00	2026-12-29 12:20:01.027871+00	success	0	0	
7	reservations	2026-12-29 12:22:13.469193+00	2026-12-29 12:22:13.486401+00	success	0	0	
8	reservations	2026-12-29 12:25:01.005462+00	2026-12-29 12:25:01.022429+00	success	0	0	
9	reservations	2026-12-29 12:30:01.034093+00	2026-12-29 12:30:01.056557+00	success	0	0	
10	reservations	2026-12-29 12:31:19.326609+00	2026-12-29 12:31:19.342294+00	success	0	0	
11	reservations	2026-12-29 12:35:01.097933+00	2026-12-29 12:35:01.193405+00	success	4	8	
12	reservations	2026-12-29 12:40:01.047409+00	2026-12-29 12:40:01.063697+00	success	0	0	
13	reservations	2026-12-29 12:45:01.055472+00	2026-12-29 12:45:01.071601+00	success	0	0	
14	reservations	2026-12-29 12:50:01.062757+00	2026-12-29 12:50:01.079959+00	success	0	0	
15	reservations	2026-12-29 12:55:01.057597+00	2026-12-29 12:55:01.079935+00	success	0	0	
16	reservations	2026-12-29 13:00:01.065997+00	2026-12-29 13:00:01.086756+00	success	2	0	
17	reservations	2026-12-29 13:05:01.062302+00	2026-12-29 13:05:01.079117+00	success	0	0	
18	reservations	2026-12-29 13:10:01.08522+00	2026-12-29 13:10:01.116274+00	success	0	0	
19	reservations	2026-12-29 13:15:01.124883+00	2026-12-29 13:15:01.158113+00	success	0	0	
20	reservations	2026-12-29 13:20:01.180051+00	2026-12-29 13:20:01.212258+00	success	0	0	
21	reservations	2026-12-29 13:25:01.166813+00	2026-12-29 13:25:01.195924+00	success	0	0	
22	reservations	2026-12-29 13:30:00.133037+00	2026-12-29 13:30:00.160643+00	success	0	0	
23	reservations	2026-12-29 13:35:00.159671+00	2026-12-29 13:35:00.189361+00	success	0	0	
24	reservations	2026-12-29 13:40:00.126351+00	2026-12-29 13:40:00.158275+00	success	0	0	
25	reservations	2026-12-29 13:45:00.92007+00	2026-12-29 13:45:00.944804+00	success	0	0	
26	reservations	2026-12-29 13:50:00.954475+00	2026-12-29 13:50:00.987493+00	success	0	0	
27	reservations	2026-12-29 13:55:01.052408+00	2026-12-29 13:55:01.081263+00	success	0	0	
28	reservations	2026-12-29 14:00:01.136616+00	2026-12-29 14:00:01.165162+00	success	0	0	
29	reservations	2026-12-29 14:05:01.068338+00	2026-12-29 14:05:01.09303+00	success	0	0	
30	reservations	2026-12-29 14:10:01.103347+00	2026-12-29 14:10:01.131453+00	success	0	0	
31	reservations	2026-12-29 14:15:01.111172+00	2026-12-29 14:15:01.142295+00	success	0	0	
32	reservations	2026-12-29 14:20:01.079163+00	2026-12-29 14:20:01.101231+00	success	0	0	
33	reservations	2026-12-29 14:25:01.08612+00	2026-12-29 14:25:01.108066+00	success	0	0	
34	reservations	2026-12-29 14:30:01.102504+00	2026-12-29 14:30:01.129288+00	success	0	0	
35	reservations	2026-12-29 14:35:01.084604+00	2026-12-29 14:35:01.107042+00	success	0	0	
36	reservations	2026-12-29 14:40:01.111031+00	2026-12-29 14:40:01.136225+00	success	0	0	
37	reservations	2026-12-29 14:45:01.102369+00	2026-12-29 14:45:01.129372+00	success	0	0	
38	reservations	2026-12-29 14:50:01.106111+00	2026-12-29 14:50:01.13373+00	success	0	0	
39	reservations	2026-12-29 14:55:01.104973+00	2026-12-29 14:55:01.131061+00	success	0	0	
40	reservations	2026-12-29 15:00:01.096617+00	2026-12-29 15:00:01.161246+00	success	2	1	
41	reservations	2026-12-29 15:05:00.130412+00	2026-12-29 15:05:00.15838+00	success	0	0	
42	reservations	2026-12-29 15:10:00.123143+00	2026-12-29 15:10:00.149844+00	success	0	0	
43	reservations	2026-12-29 15:15:00.125096+00	2026-12-29 15:15:00.153506+00	success	0	0	
44	reservations	2026-12-29 15:20:00.12592+00	2026-12-29 15:20:00.150831+00	success	0	0	
45	reservations	2026-12-29 15:25:00.111712+00	2026-12-29 15:25:00.134817+00	success	0	0	
46	reservations	2026-12-29 15:30:00.12158+00	2026-12-29 15:30:00.144757+00	success	0	0	
47	reservations	2026-12-29 15:35:00.129085+00	2026-12-29 15:35:00.155887+00	success	0	0	
48	reservations	2026-12-29 15:40:00.123703+00	2026-12-29 15:40:00.148648+00	success	0	0	
49	reservations	2026-12-29 15:45:00.161444+00	2026-12-29 15:45:00.185815+00	success	0	0	
50	reservations	2026-12-29 15:50:00.13515+00	2026-12-29 15:50:00.16464+00	success	0	0	
51	reservations	2026-12-29 15:55:00.136648+00	2026-12-29 15:55:00.162332+00	success	0	0	
52	reservations	2026-12-29 16:00:00.136787+00	2026-12-29 16:00:00.161583+00	success	0	0	
53	reservations	2026-12-29 16:05:00.148439+00	2026-12-29 16:05:00.171257+00	success	0	0	
54	reservations	2026-12-29 16:10:00.124992+00	2026-12-29 16:10:00.148554+00	success	0	0	
87	reservations	2026-12-30 11:55:00.909917+00	2026-12-30 11:55:00.944105+00	success	6	0	
88	reservations	2026-12-30 12:00:00.986966+00	2026-12-30 12:00:01.010797+00	success	0	0	
89	reservations	2026-12-30 12:05:00.946801+00	2026-12-30 12:05:00.97656+00	success	0	0	
90	reservations	2026-12-30 12:10:00.930911+00	2026-12-30 12:10:00.954194+00	success	0	0	
91	reservations	2026-12-30 12:15:00.972197+00	2026-12-30 12:15:01.008758+00	success	0	0	
92	reservations	2026-12-30 12:20:01.022677+00	2026-12-30 12:20:01.050387+00	success	0	0	
93	reservations	2026-12-30 12:25:01.010788+00	2026-12-30 12:25:01.042059+00	success	0	0	
\.


--
-- Data for Name: dormitories; Type: TABLE DATA; Schema: public; Owner: -
--

COPY public.dormitories (id, code, name, campus, address, description, created_at) FROM stdin;
1	DS-1	Rumcajs	Czyżyny	ul. Skarżyńskiego 3	Siłownia • Sala bilardowa • Sala telewizyjna	2026-12-29 11:54:05.549507+00
2	DS-2	Leon	Czyżyny	ul. Skarżyńskiego 5	Siłownia • Sala bilardowa • Sala telewizyjna	2026-12-29 11:54:05.549507+00
3	DS-3	Bartek	Czyżyny	ul. Skarżyńskiego 7	Strefa chillout • Sala gier planszowych i konsol	2026-12-29 11:54:05.549507+00
4	DS-4	Balon	Czyżyny	ul. Skarżyńskiego 9	Nowoczesna pralnia automatyczna • Ping-pong • Sala wielofunkcyjna	2026-12-29 11:54:05.549507+00
\.


--
-- Data for Name: reservations; Type: TABLE DATA; Schema: public; Owner: -
--

COPY public.reservations (id, room_id, user_id, starts_at, ends_at, status, key_pin, notes, cancelled_at, cancelled_by, reminder_sent_at, created_at, updated_at) FROM stdin;
16	11	1	2026-12-30 07:00:00+00	2026-12-30 09:00:00+00	cancelled	8485	INFRA-06.3 smoke check	2026-12-29 12:31:39.5174+00	1	\N	2026-12-29 12:31:39.470691+00	2026-12-29 12:31:39.5174+00
3	12	2	2026-12-29 07:00:00+00	2026-12-29 09:00:00+00	expired	1208	Rezerwacja demonstracyjna (pełne obłożenie dnia)	\N	\N	\N	2026-12-29 12:31:37.833651+00	2026-12-29 12:35:01.102955+00
6	12	2	2026-12-29 09:00:00+00	2026-12-29 11:00:00+00	expired	1210	Rezerwacja demonstracyjna (pełne obłożenie dnia)	\N	\N	\N	2026-12-29 12:31:37.833651+00	2026-12-29 12:35:01.102955+00
9	23	2	2026-12-29 09:00:00+00	2026-12-29 11:00:00+00	expired	2310	Rezerwacja demonstracyjna (pełne obłożenie dnia)	\N	\N	\N	2026-12-29 12:31:37.833651+00	2026-12-29 12:35:01.102955+00
12	23	2	2026-12-29 07:00:00+00	2026-12-29 09:00:00+00	expired	2308	Rezerwacja demonstracyjna (pełne obłożenie dnia)	\N	\N	\N	2026-12-29 12:31:37.833651+00	2026-12-29 12:35:01.102955+00
7	23	2	2026-12-29 11:00:00+00	2026-12-29 13:00:00+00	expired	2312	Rezerwacja demonstracyjna (pełne obłożenie dnia)	\N	\N	\N	2026-12-29 12:31:37.833651+00	2026-12-29 13:00:01.072275+00
8	12	2	2026-12-29 11:00:00+00	2026-12-29 13:00:00+00	expired	1212	Rezerwacja demonstracyjna (pełne obłożenie dnia)	\N	\N	\N	2026-12-29 12:31:37.833651+00	2026-12-29 13:00:01.072275+00
5	12	2	2026-12-29 13:00:00+00	2026-12-29 15:00:00+00	expired	1214	Rezerwacja demonstracyjna (pełne obłożenie dnia)	\N	\N	2026-12-29 12:35:01.123211+00	2026-12-29 12:31:37.833651+00	2026-12-29 15:00:01.103314+00
10	23	2	2026-12-29 13:00:00+00	2026-12-29 15:00:00+00	expired	2314	Rezerwacja demonstracyjna (pełne obłożenie dnia)	\N	\N	2026-12-29 12:35:01.144004+00	2026-12-29 12:31:37.833651+00	2026-12-29 15:00:01.103314+00
15	1	1	2026-12-30 15:00:00+00	2026-12-30 17:00:00+00	confirmed	4821	Trening po zajęciach	\N	\N	2026-12-29 15:00:01.120347+00	2026-12-29 12:31:37.833651+00	2026-12-29 15:00:01.120347+00
2	12	2	2026-12-29 15:00:00+00	2026-12-29 17:00:00+00	expired	1216	Rezerwacja demonstracyjna (pełne obłożenie dnia)	\N	\N	2026-12-29 12:35:01.15138+00	2026-12-29 12:31:37.833651+00	2026-12-30 11:55:00.915606+00
13	23	2	2026-12-29 15:00:00+00	2026-12-29 17:00:00+00	expired	2316	Rezerwacja demonstracyjna (pełne obłożenie dnia)	\N	\N	2026-12-29 12:35:01.158437+00	2026-12-29 12:31:37.833651+00	2026-12-30 11:55:00.915606+00
1	12	2	2026-12-29 17:00:00+00	2026-12-29 19:00:00+00	expired	1218	Rezerwacja demonstracyjna (pełne obłożenie dnia)	\N	\N	2026-12-29 12:35:01.165286+00	2026-12-29 12:31:37.833651+00	2026-12-30 11:55:00.915606+00
14	23	2	2026-12-29 17:00:00+00	2026-12-29 19:00:00+00	expired	2318	Rezerwacja demonstracyjna (pełne obłożenie dnia)	\N	\N	2026-12-29 12:35:01.173652+00	2026-12-29 12:31:37.833651+00	2026-12-30 11:55:00.915606+00
4	23	2	2026-12-29 19:00:00+00	2026-12-29 21:00:00+00	expired	2320	Rezerwacja demonstracyjna (pełne obłożenie dnia)	\N	\N	2026-12-29 12:35:01.181064+00	2026-12-29 12:31:37.833651+00	2026-12-30 11:55:00.915606+00
11	12	2	2026-12-29 19:00:00+00	2026-12-29 21:00:00+00	expired	1220	Rezerwacja demonstracyjna (pełne obłożenie dnia)	\N	\N	2026-12-29 12:35:01.186952+00	2026-12-29 12:31:37.833651+00	2026-12-30 11:55:00.915606+00
\.


--
-- Data for Name: room_booking_rules; Type: TABLE DATA; Schema: public; Owner: -
--

COPY public.room_booking_rules (id, dormitory_id, room_id, category, rule_key, rule_value, description, is_active, created_at, updated_at) FROM stdin;
1	\N	\N	laundry	restrict_to_resident_dormitory	true	Pralnia dostępna wyłącznie dla mieszkańców danego akademika.	t	2026-12-29 12:31:37.833651+00	2026-12-29 12:31:37.833651+00
2	\N	\N	laundry	max_duration_hours	2	Maksymalny czas jednej rezerwacji pralni to 2 godziny.	t	2026-12-29 12:31:37.833651+00	2026-12-29 12:31:37.833651+00
3	\N	\N	laundry	max_daily_hours	4	Maksymalny dzienny limit rezerwacji pralni to 4 godziny.	t	2026-12-29 12:31:37.833651+00	2026-12-29 12:31:37.833651+00
4	\N	\N	billiards	max_duration_hours	2	Maksymalny czas jednej rezerwacji sali bilardowej to 2 godziny.	t	2026-12-29 12:31:37.833651+00	2026-12-29 12:31:37.833651+00
5	\N	\N	billiards	max_daily_hours	4	Maksymalny dzienny limit rezerwacji sali bilardowej to 4 godziny.	t	2026-12-29 12:31:37.833651+00	2026-12-29 12:31:37.833651+00
6	\N	\N	tabletennis	max_duration_hours	2	Maksymalny czas jednej rezerwacji tenisa stołowego to 2 godziny.	t	2026-12-29 12:31:37.833651+00	2026-12-29 12:31:37.833651+00
7	\N	\N	tabletennis	max_daily_hours	4	Maksymalny dzienny limit rezerwacji tenisa stołowego to 4 godziny.	t	2026-12-29 12:31:37.833651+00	2026-12-29 12:31:37.833651+00
8	\N	\N	cinema	max_duration_hours	4	Maksymalny czas jednej rezerwacji sali kinowej to 4 godziny.	t	2026-12-29 12:31:37.833651+00	2026-12-29 12:31:37.833651+00
9	\N	\N	cinema	max_daily_hours	4	Maksymalny dzienny limit rezerwacji sali kinowej to 4 godziny.	t	2026-12-29 12:31:37.833651+00	2026-12-29 12:31:37.833651+00
10	\N	\N	boardgames	max_duration_hours	4	Maksymalny czas jednej rezerwacji sali gier to 4 godziny.	t	2026-12-29 12:31:37.833651+00	2026-12-29 12:31:37.833651+00
11	\N	\N	boardgames	max_daily_hours	4	Maksymalny dzienny limit rezerwacji sali gier to 4 godziny.	t	2026-12-29 12:31:37.833651+00	2026-12-29 12:31:37.833651+00
12	\N	\N	chillout	max_duration_hours	4	Maksymalny czas jednej rezerwacji strefy chillout to 4 godziny.	t	2026-12-29 12:31:37.833651+00	2026-12-29 12:31:37.833651+00
13	\N	\N	chillout	max_daily_hours	4	Maksymalny dzienny limit rezerwacji strefy chillout to 4 godziny.	t	2026-12-29 12:31:37.833651+00	2026-12-29 12:31:37.833651+00
14	\N	\N	study	max_duration_hours	4	Maksymalny czas jednej rezerwacji sali cichej nauki to 4 godziny.	t	2026-12-29 12:31:37.833651+00	2026-12-29 12:31:37.833651+00
15	\N	\N	study	max_daily_hours	6	Maksymalny dzienny limit rezerwacji sali cichej nauki to 6 godzin.	t	2026-12-29 12:31:37.833651+00	2026-12-29 12:31:37.833651+00
\.


--
-- Data for Name: schema_migrations; Type: TABLE DATA; Schema: public; Owner: -
--

COPY public.schema_migrations (version, applied_at) FROM stdin;
0001_init_dormitories.sql	2026-12-29 11:54:58.300265+00
0002_init_users.sql	2026-12-29 11:54:58.309088+00
0003_users_blocking.sql	2026-12-29 11:54:58.317237+00
0004_users_email_verification.sql	2026-12-29 11:54:58.338039+00
0005_users_password_reset_and_magic_login.sql	2026-12-29 11:54:58.351719+00
0006_users_session_version.sql	2026-12-29 11:54:58.365786+00
0007_init_common_rooms.sql	2026-12-29 11:54:58.376096+00
0008_init_reservations.sql	2026-12-29 11:54:58.404018+00
0009_init_cron_runs.sql	2026-12-29 11:54:58.502591+00
0010_init_auth_audit_logs.sql	2026-12-29 13:11:02.744154+00
0011_auth_audit_logs_profile_events.sql	2026-12-30 11:50:42.327433+00
0012_auth_audit_logs_reauth_events.sql	2026-12-30 12:27:32.894771+00
\.


--
-- Data for Name: users; Type: TABLE DATA; Schema: public; Owner: -
--

COPY public.users (id, dormitory_id, identifier, email, password_hash, full_name, room_number, role, created_at, is_blocked, blocked_at, blocked_by, blocked_reason, updated_at, email_verified_at, email_verification_token_hash, email_verification_expires_at, password_reset_token_hash, password_reset_expires_at, magic_login_token_hash, magic_login_expires_at, session_version) FROM stdin;
2	4	portier1	portiernia.ds4@pk.edu.pl	$argon2id$v=19$m=65536,t=4,p=1$L0tPdHFTNEYwSmJja2FoZA$Hdrsb0WariuORS67VZBcLZhh5klnCSHF0NB1C5D2QFY	Marek Nowak	Portiernia	porter	2026-12-29 11:54:05.553883+00	f	\N	\N	\N	2026-12-29 11:54:58.338039+00	2026-12-29 11:54:05.553883+00	\N	\N	\N	\N	\N	\N	1
3	1	adm1	administracja.osiedle@pk.edu.pl	$argon2id$v=19$m=65536,t=4,p=1$NmVEWFhxSThyNlNmdXFQRQ$cPCLYu7NnwyNA2cGIdlTz/1mQrcoD3PmAFB6lOypAmE	Anna Kowalska	Biuro 101	administration	2026-12-29 11:54:05.553883+00	f	\N	\N	\N	2026-12-29 11:54:58.338039+00	2026-12-29 11:54:05.553883+00	\N	\N	\N	\N	\N	\N	1
4	4	root	admin.osiedle@pk.edu.pl	$argon2id$v=19$m=65536,t=4,p=1$QmtObzNOcTZXWGcyT3cwWQ$Jdq44z8I8JoG/2i1FEPybN2LldAzYcv8bKrAByXq4X0	Administrator Systemu	\N	admin	2026-12-29 11:54:05.553883+00	f	\N	\N	\N	2026-12-29 11:54:58.338039+00	2026-12-29 11:54:05.553883+00	\N	\N	\N	\N	\N	\N	1
1	4	123456	piotr.katniak@student.pk.edu.pl	$argon2id$v=19$m=65536,t=4,p=1$c2xNRXM5bnRSVlF4UkVUZg$+hi42FaZk0sgg6mIrPBSoWkbs5dYdeDokMXCABjDMdQ	Piotr Kątniak	330	student	2026-12-29 11:54:05.553883+00	f	\N	\N	\N	2026-12-30 11:51:51.922956+00	2026-12-29 11:54:05.553883+00	\N	\N	\N	\N	\N	\N	3
\.


--
-- Name: auth_audit_logs_id_seq; Type: SEQUENCE SET; Schema: public; Owner: -
--

SELECT pg_catalog.setval('public.auth_audit_logs_id_seq', 208, true);


--
-- Name: common_rooms_id_seq; Type: SEQUENCE SET; Schema: public; Owner: -
--

SELECT pg_catalog.setval('public.common_rooms_id_seq', 47, true);


--
-- Name: cron_runs_id_seq; Type: SEQUENCE SET; Schema: public; Owner: -
--

SELECT pg_catalog.setval('public.cron_runs_id_seq', 93, true);


--
-- Name: dormitories_id_seq; Type: SEQUENCE SET; Schema: public; Owner: -
--

SELECT pg_catalog.setval('public.dormitories_id_seq', 8, true);


--
-- Name: reservations_id_seq; Type: SEQUENCE SET; Schema: public; Owner: -
--

SELECT pg_catalog.setval('public.reservations_id_seq', 23, true);


--
-- Name: room_booking_rules_id_seq; Type: SEQUENCE SET; Schema: public; Owner: -
--

SELECT pg_catalog.setval('public.room_booking_rules_id_seq', 15, true);


--
-- Name: users_id_seq; Type: SEQUENCE SET; Schema: public; Owner: -
--

SELECT pg_catalog.setval('public.users_id_seq', 19, true);


--
-- Name: auth_audit_logs auth_audit_logs_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.auth_audit_logs
    ADD CONSTRAINT auth_audit_logs_pkey PRIMARY KEY (id);


--
-- Name: common_rooms common_rooms_code_key; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.common_rooms
    ADD CONSTRAINT common_rooms_code_key UNIQUE (code);


--
-- Name: common_rooms common_rooms_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.common_rooms
    ADD CONSTRAINT common_rooms_pkey PRIMARY KEY (id);


--
-- Name: cron_runs cron_runs_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.cron_runs
    ADD CONSTRAINT cron_runs_pkey PRIMARY KEY (id);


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
-- Name: reservations excl_reservations_no_overlap; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.reservations
    ADD CONSTRAINT excl_reservations_no_overlap EXCLUDE USING gist (room_id WITH =, tstzrange(starts_at, ends_at, '[)'::text) WITH &&) WHERE (((status)::text = 'confirmed'::text));


--
-- Name: reservations reservations_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.reservations
    ADD CONSTRAINT reservations_pkey PRIMARY KEY (id);


--
-- Name: room_booking_rules room_booking_rules_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.room_booking_rules
    ADD CONSTRAINT room_booking_rules_pkey PRIMARY KEY (id);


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
-- Name: idx_auth_audit_logs_account_window; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX idx_auth_audit_logs_account_window ON public.auth_audit_logs USING btree (dormitory_id, lower((identifier_attempted)::text), created_at DESC) WHERE (identifier_attempted IS NOT NULL);


--
-- Name: idx_auth_audit_logs_event_created; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX idx_auth_audit_logs_event_created ON public.auth_audit_logs USING btree (event_type, created_at DESC);


--
-- Name: idx_auth_audit_logs_ip_window; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX idx_auth_audit_logs_ip_window ON public.auth_audit_logs USING btree (ip_address, created_at DESC);


--
-- Name: idx_auth_audit_logs_user_created; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX idx_auth_audit_logs_user_created ON public.auth_audit_logs USING btree (user_id, created_at DESC) WHERE (user_id IS NOT NULL);


--
-- Name: idx_common_rooms_active_status; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX idx_common_rooms_active_status ON public.common_rooms USING btree (is_active, availability_status);


--
-- Name: idx_common_rooms_dormitory_category; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX idx_common_rooms_dormitory_category ON public.common_rooms USING btree (dormitory_id, category);


--
-- Name: idx_cron_runs_job_started; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX idx_cron_runs_job_started ON public.cron_runs USING btree (job_name, started_at DESC);


--
-- Name: idx_reservations_cron_reminder; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX idx_reservations_cron_reminder ON public.reservations USING btree (status, starts_at) WHERE (((status)::text = 'confirmed'::text) AND (reminder_sent_at IS NULL));


--
-- Name: idx_reservations_room_time; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX idx_reservations_room_time ON public.reservations USING btree (room_id, starts_at, ends_at);


--
-- Name: idx_reservations_user_status; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX idx_reservations_user_status ON public.reservations USING btree (user_id, status, starts_at);


--
-- Name: idx_room_booking_rules_active; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX idx_room_booking_rules_active ON public.room_booking_rules USING btree (is_active, category, room_id);


--
-- Name: idx_users_blocked_by; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX idx_users_blocked_by ON public.users USING btree (blocked_by) WHERE (blocked_by IS NOT NULL);


--
-- Name: idx_users_dormitory_id; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX idx_users_dormitory_id ON public.users USING btree (dormitory_id);


--
-- Name: idx_users_email_verification_token_hash; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX idx_users_email_verification_token_hash ON public.users USING btree (email_verification_token_hash) WHERE (email_verification_token_hash IS NOT NULL);


--
-- Name: idx_users_is_blocked; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX idx_users_is_blocked ON public.users USING btree (is_blocked) WHERE (is_blocked = true);


--
-- Name: idx_users_magic_login_token_hash; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX idx_users_magic_login_token_hash ON public.users USING btree (magic_login_token_hash) WHERE (magic_login_token_hash IS NOT NULL);


--
-- Name: idx_users_password_reset_token_hash; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX idx_users_password_reset_token_hash ON public.users USING btree (password_reset_token_hash) WHERE (password_reset_token_hash IS NOT NULL);


--
-- Name: uq_room_booking_rules_cat_dorm_key; Type: INDEX; Schema: public; Owner: -
--

CREATE UNIQUE INDEX uq_room_booking_rules_cat_dorm_key ON public.room_booking_rules USING btree (COALESCE(dormitory_id, (0)::bigint), category, rule_key) WHERE ((room_id IS NULL) AND (category IS NOT NULL));


--
-- Name: uq_room_booking_rules_room_key; Type: INDEX; Schema: public; Owner: -
--

CREATE UNIQUE INDEX uq_room_booking_rules_room_key ON public.room_booking_rules USING btree (room_id, rule_key) WHERE (room_id IS NOT NULL);


--
-- Name: common_rooms trg_common_rooms_set_updated_at; Type: TRIGGER; Schema: public; Owner: -
--

CREATE TRIGGER trg_common_rooms_set_updated_at BEFORE UPDATE ON public.common_rooms FOR EACH ROW EXECUTE FUNCTION public.set_updated_at();


--
-- Name: reservations trg_reservations_set_updated_at; Type: TRIGGER; Schema: public; Owner: -
--

CREATE TRIGGER trg_reservations_set_updated_at BEFORE UPDATE ON public.reservations FOR EACH ROW EXECUTE FUNCTION public.set_updated_at();


--
-- Name: room_booking_rules trg_room_booking_rules_set_updated_at; Type: TRIGGER; Schema: public; Owner: -
--

CREATE TRIGGER trg_room_booking_rules_set_updated_at BEFORE UPDATE ON public.room_booking_rules FOR EACH ROW EXECUTE FUNCTION public.set_updated_at();


--
-- Name: users trg_users_set_updated_at; Type: TRIGGER; Schema: public; Owner: -
--

CREATE TRIGGER trg_users_set_updated_at BEFORE UPDATE ON public.users FOR EACH ROW EXECUTE FUNCTION public.set_updated_at();


--
-- Name: auth_audit_logs auth_audit_logs_actor_user_id_fkey; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.auth_audit_logs
    ADD CONSTRAINT auth_audit_logs_actor_user_id_fkey FOREIGN KEY (actor_user_id) REFERENCES public.users(id) ON DELETE SET NULL;


--
-- Name: auth_audit_logs auth_audit_logs_dormitory_id_fkey; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.auth_audit_logs
    ADD CONSTRAINT auth_audit_logs_dormitory_id_fkey FOREIGN KEY (dormitory_id) REFERENCES public.dormitories(id) ON DELETE SET NULL;


--
-- Name: auth_audit_logs auth_audit_logs_user_id_fkey; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.auth_audit_logs
    ADD CONSTRAINT auth_audit_logs_user_id_fkey FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE SET NULL;


--
-- Name: common_rooms common_rooms_dormitory_id_fkey; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.common_rooms
    ADD CONSTRAINT common_rooms_dormitory_id_fkey FOREIGN KEY (dormitory_id) REFERENCES public.dormitories(id) ON DELETE RESTRICT;


--
-- Name: reservations reservations_cancelled_by_fkey; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.reservations
    ADD CONSTRAINT reservations_cancelled_by_fkey FOREIGN KEY (cancelled_by) REFERENCES public.users(id) ON DELETE SET NULL;


--
-- Name: reservations reservations_room_id_fkey; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.reservations
    ADD CONSTRAINT reservations_room_id_fkey FOREIGN KEY (room_id) REFERENCES public.common_rooms(id) ON DELETE RESTRICT;


--
-- Name: reservations reservations_user_id_fkey; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.reservations
    ADD CONSTRAINT reservations_user_id_fkey FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: room_booking_rules room_booking_rules_dormitory_id_fkey; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.room_booking_rules
    ADD CONSTRAINT room_booking_rules_dormitory_id_fkey FOREIGN KEY (dormitory_id) REFERENCES public.dormitories(id) ON DELETE CASCADE;


--
-- Name: room_booking_rules room_booking_rules_room_id_fkey; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.room_booking_rules
    ADD CONSTRAINT room_booking_rules_room_id_fkey FOREIGN KEY (room_id) REFERENCES public.common_rooms(id) ON DELETE CASCADE;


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

\unrestrict RCNNgM6zy431q70OfIKaV3vHai7UUfDeI2tWJzbCkUDoKy4m7UfC21y1YCXPWPl

