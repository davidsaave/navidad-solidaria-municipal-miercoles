-- ============================================================================
-- Navidad Solidaria Municipal · Script de base de datos (PostgreSQL 17)
-- Proyecto Integrado TIHI43 · INACAP Sede Santiago Sur
--
-- Contenido:
--   1. DDL: 48 tablas con llaves primarias, llaves foráneas, restricciones
--      CHECK y UNIQUE, índices, funciones y disparadores. Se generó con
--      pg_dump a partir de las migraciones de Laravel del proyecto.
--   2. DML base: registro de migraciones aplicadas, roles y permisos.
--   3. DML de prueba: territorios, organizaciones, puntos, campaña, horarios,
--      juguetes, existencias, beneficiarios e inscripciones ficticias.
--
-- Ejecución (en una base vacía):
--   createdb navidad_tihi43
--   psql -d navidad_tihi43 -v ON_ERROR_STOP=1 -f Base_de_datos.sql
--
-- Este script reemplaza a "php artisan migrate": no ejecute las migraciones
-- sobre una base creada con este archivo.
-- ============================================================================

-- ============================================================================
-- 1. DDL
-- ============================================================================
--
-- PostgreSQL database dump
--

\restrict b3tqo08AiO3M8mO9g6ACEtfpCouSwahvkCDPFzIyYDzFDfRJnB7Y300G6dk5Snx

-- Dumped from database version 17.12
-- Dumped by pg_dump version 17.12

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
-- Name: preserve_registration_rejection_history(); Type: FUNCTION; Schema: public; Owner: -
--

CREATE FUNCTION public.preserve_registration_rejection_history() RETURNS trigger
    LANGUAGE plpgsql
    AS $$
BEGIN
    IF TG_OP = 'DELETE' THEN
        RAISE EXCEPTION 'Rejection requests must be retained' USING ERRCODE = '23514';
    END IF;
    IF OLD.status <> 'pendiente' OR NEW.status = 'pendiente'
        OR (NEW.id, NEW.campaign_registration_id, NEW.requester_id, NEW.reason, NEW.requested_at)
            IS DISTINCT FROM (OLD.id, OLD.campaign_registration_id, OLD.requester_id, OLD.reason, OLD.requested_at) THEN
        RAISE EXCEPTION 'Only pending requests can be resolved' USING ERRCODE = '23514';
    END IF;
    RETURN NEW;
END;
$$;


--
-- Name: protect_activity_logs(); Type: FUNCTION; Schema: public; Owner: -
--

CREATE FUNCTION public.protect_activity_logs() RETURNS trigger
    LANGUAGE plpgsql
    AS $$
BEGIN
    IF coalesce(current_setting('nsm.audit_maintenance', true), '') = 'on'
        AND pg_has_role(current_user, (SELECT relowner FROM pg_class WHERE oid = TG_RELID), 'MEMBER') THEN
        IF TG_OP = 'DELETE' THEN
            RETURN OLD;
        ELSIF TG_OP = 'UPDATE' THEN
            RETURN NEW;
        END IF;
        RETURN NULL;
    END IF;
    IF TG_OP = 'UPDATE' THEN
        IF OLD.actor_user_id IS NOT NULL AND NEW.actor_user_id IS NULL
            AND NOT EXISTS (SELECT 1 FROM users WHERE id = OLD.actor_user_id)
            AND NEW.id = OLD.id AND NEW.event = OLD.event
            AND NEW.subject_type IS NOT DISTINCT FROM OLD.subject_type
            AND NEW.subject_id IS NOT DISTINCT FROM OLD.subject_id
            AND NEW.metadata::text IS NOT DISTINCT FROM OLD.metadata::text
            AND NEW.created_at = OLD.created_at THEN
            RETURN NEW;
        END IF;
    END IF;
    RAISE EXCEPTION 'El registro de auditoría es inmutable.' USING ERRCODE = 'insufficient_privilege';
END;
$$;


--
-- Name: synchronize_campaign_effective_award(); Type: FUNCTION; Schema: public; Owner: -
--

CREATE FUNCTION public.synchronize_campaign_effective_award() RETURNS trigger
    LANGUAGE plpgsql
    AS $$
BEGIN
    PERFORM pg_advisory_xact_lock(20261201, 33);
    DELETE FROM campaign_effective_awards WHERE delivery_id = NEW.id;
    IF NEW.status = 'entregada' THEN
        INSERT INTO campaign_effective_awards (campaign_id, child_id, delivery_id)
        SELECT r.campaign_id, coalesce(c.municipal_canonical_id, c.id), NEW.id
        FROM campaign_registrations r JOIN children c ON c.id = r.child_id
        WHERE r.id = NEW.campaign_registration_id;
    END IF;
    RETURN NEW;
END;
$$;


SET default_tablespace = '';

SET default_table_access_method = heap;

--
-- Name: activity_logs; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.activity_logs (
    id bigint NOT NULL,
    actor_user_id bigint,
    event character varying(120) NOT NULL,
    subject_type character varying(255),
    subject_id bigint,
    metadata json,
    created_at timestamp(0) with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL
);


--
-- Name: activity_logs_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.activity_logs_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: activity_logs_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.activity_logs_id_seq OWNED BY public.activity_logs.id;


--
-- Name: administration_installation; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.administration_installation (
    singleton boolean NOT NULL,
    installation_id uuid NOT NULL,
    environment character varying(32) NOT NULL,
    state character varying(16) NOT NULL,
    CONSTRAINT administration_installation_state_check CHECK ((singleton AND ((state)::text = ANY ((ARRAY['initial'::character varying, 'established'::character varying])::text[]))))
);


--
-- Name: cache; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.cache (
    key character varying(255) NOT NULL,
    value text NOT NULL,
    expiration bigint NOT NULL
);


--
-- Name: cache_locks; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.cache_locks (
    key character varying(255) NOT NULL,
    owner character varying(255) NOT NULL,
    expiration bigint NOT NULL
);


--
-- Name: campaign_code_counters; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.campaign_code_counters (
    campaign_id bigint NOT NULL,
    last_number integer DEFAULT 0 NOT NULL,
    created_at timestamp(0) with time zone,
    updated_at timestamp(0) with time zone,
    CONSTRAINT campaign_code_counter_number_check CHECK ((last_number >= 0))
);


--
-- Name: campaign_effective_awards; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.campaign_effective_awards (
    campaign_id bigint NOT NULL,
    child_id bigint NOT NULL,
    delivery_id bigint NOT NULL
);


--
-- Name: campaign_registrations; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.campaign_registrations (
    id bigint NOT NULL,
    campaign_id bigint NOT NULL,
    child_id bigint NOT NULL,
    delivery_point_id bigint NOT NULL,
    sequence_number integer NOT NULL,
    code character varying(32) NOT NULL,
    status character varying(255) DEFAULT 'registrado'::character varying NOT NULL,
    registered_at timestamp(0) with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    cancelled_at timestamp(0) with time zone,
    cancellation_reason character varying(500),
    created_by bigint,
    created_at timestamp(0) with time zone,
    updated_at timestamp(0) with time zone,
    organization_id bigint,
    age_reference_on date,
    validation_status character varying(25),
    duplicate_justification text,
    CONSTRAINT campaign_registration_cancel_check CHECK (((((status)::text = 'anulado'::text) AND (cancelled_at IS NOT NULL) AND (cancellation_reason IS NOT NULL) AND (length(btrim((cancellation_reason)::text)) > 0)) OR (((status)::text <> 'anulado'::text) AND (cancelled_at IS NULL) AND (cancellation_reason IS NULL)))),
    CONSTRAINT campaign_registration_sequence_check CHECK ((sequence_number > 0)),
    CONSTRAINT campaign_registrations_status_check CHECK (((status)::text = ANY ((ARRAY['registrado'::character varying, 'juguete_asignado'::character varying, 'entregado'::character varying, 'anulado'::character varying])::text[]))),
    CONSTRAINT municipal_validation_status_check CHECK (((validation_status)::text = ANY ((ARRAY['pending'::character varying, 'validated'::character varying, 'observed'::character varying, 'duplicate'::character varying])::text[]))),
    CONSTRAINT registration_duplicate_justification_check CHECK (((duplicate_justification IS NULL) OR (length(btrim(duplicate_justification)) >= 15)))
);


--
-- Name: campaign_registrations_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.campaign_registrations_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: campaign_registrations_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.campaign_registrations_id_seq OWNED BY public.campaign_registrations.id;


--
-- Name: campaigns; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.campaigns (
    id bigint NOT NULL,
    name character varying(120) NOT NULL,
    year smallint NOT NULL,
    starts_on date,
    ends_on date,
    status character varying(255) DEFAULT 'draft'::character varying NOT NULL,
    created_by bigint,
    created_at timestamp(0) with time zone,
    updated_at timestamp(0) with time zone,
    description text,
    CONSTRAINT campaigns_dates_check CHECK (((starts_on IS NULL) OR (ends_on IS NULL) OR (ends_on >= starts_on))),
    CONSTRAINT campaigns_status_check CHECK (((status)::text = ANY ((ARRAY['draft'::character varying, 'open'::character varying, 'closed'::character varying, 'archived'::character varying])::text[]))),
    CONSTRAINT campaigns_year_check CHECK (((year >= 2000) AND (year <= 9999)))
);


--
-- Name: campaigns_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.campaigns_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: campaigns_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.campaigns_id_seq OWNED BY public.campaigns.id;


--
-- Name: child_guardians; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.child_guardians (
    id bigint NOT NULL,
    child_id bigint NOT NULL,
    guardian_id bigint NOT NULL,
    relationship character varying(40) NOT NULL,
    is_primary boolean DEFAULT false NOT NULL,
    authorized_to_collect boolean DEFAULT false NOT NULL,
    ended_at timestamp(0) with time zone,
    created_by bigint,
    created_at timestamp(0) with time zone,
    updated_at timestamp(0) with time zone
);


--
-- Name: child_guardians_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.child_guardians_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: child_guardians_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.child_guardians_id_seq OWNED BY public.child_guardians.id;


--
-- Name: children; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.children (
    id bigint NOT NULL,
    first_name character varying(100) NOT NULL,
    last_name character varying(100) NOT NULL,
    second_last_name character varying(100),
    birth_date date NOT NULL,
    rut_ciphertext text,
    rut_hmac character(64),
    status character varying(255) DEFAULT 'active'::character varying NOT NULL,
    duplicate_review_status character varying(255) DEFAULT 'no_aplica'::character varying NOT NULL,
    duplicate_reviewed_by bigint,
    possible_duplicate_of bigint,
    duplicate_reviewed_at timestamp(0) with time zone,
    created_by bigint,
    created_at timestamp(0) with time zone,
    updated_at timestamp(0) with time zone,
    sex character varying(20),
    address character varying(255),
    sector_id bigint,
    observations text,
    municipal_canonical_id bigint,
    document_type character varying(3),
    CONSTRAINT children_document_pair_check CHECK (((document_type IS NULL) = (rut_hmac IS NULL))),
    CONSTRAINT children_document_type_check CHECK (((document_type)::text = ANY ((ARRAY['rut'::character varying, 'ipe'::character varying])::text[]))),
    CONSTRAINT children_duplicate_review_status_check CHECK (((duplicate_review_status)::text = ANY ((ARRAY['no_aplica'::character varying, 'pendiente'::character varying, 'no_duplicado'::character varying, 'duplicado_confirmado'::character varying])::text[]))),
    CONSTRAINT children_rut_hmac_check CHECK (((rut_hmac IS NULL) OR (rut_hmac ~ '^[0-9a-f]{64}$'::text))),
    CONSTRAINT children_rut_pair_check CHECK (((rut_ciphertext IS NULL) = (rut_hmac IS NULL))),
    CONSTRAINT children_status_check CHECK (((status)::text = ANY ((ARRAY['active'::character varying, 'archived'::character varying])::text[]))),
    CONSTRAINT municipal_identity_not_self CHECK ((municipal_canonical_id <> id))
);


--
-- Name: children_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.children_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: children_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.children_id_seq OWNED BY public.children.id;


--
-- Name: deliveries; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.deliveries (
    id bigint NOT NULL,
    campaign_registration_id bigint NOT NULL,
    child_id bigint NOT NULL,
    status character varying(255) DEFAULT 'entregada'::character varying NOT NULL,
    recipient_type character varying(255) NOT NULL,
    receiver_guardian_id bigint,
    receiver_guardian_link_id bigint,
    delivery_authorization_id bigint,
    recipient_name_snapshot character varying(200) NOT NULL,
    delivered_by bigint NOT NULL,
    delivered_at timestamp(0) with time zone NOT NULL,
    voided_by bigint,
    void_approved_by bigint,
    voided_at timestamp(0) with time zone,
    void_reason character varying(1000),
    created_at timestamp(0) with time zone,
    updated_at timestamp(0) with time zone,
    subsidiary_justification text,
    representative_name character varying(200),
    representative_rut_ciphertext text,
    representative_rut_hmac character(64),
    representative_organization_id bigint,
    representative_signed_at timestamp(0) with time zone,
    id_scan_format character varying(10),
    id_scan_sha256 character(64),
    id_scanned_at timestamp(0) with time zone,
    CONSTRAINT deliveries_id_scan_check CHECK ((((id_scan_format IS NULL) AND (id_scan_sha256 IS NULL) AND (id_scanned_at IS NULL)) OR (((id_scan_format)::text = ANY ((ARRAY['qr'::character varying, 'pdf417'::character varying])::text[])) AND (id_scan_sha256 ~ '^[0-9a-f]{64}$'::text) AND (id_scanned_at IS NOT NULL)))),
    CONSTRAINT deliveries_recipient_fields_check CHECK (((((recipient_type)::text = 'apoderado'::text) AND (receiver_guardian_id IS NOT NULL) AND (receiver_guardian_link_id IS NOT NULL) AND (delivery_authorization_id IS NULL)) OR (((recipient_type)::text = 'tercero_autorizado'::text) AND (receiver_guardian_id IS NULL) AND (receiver_guardian_link_id IS NULL) AND (delivery_authorization_id IS NOT NULL)) OR (((recipient_type)::text = 'retiro_subsidiario'::text) AND (receiver_guardian_id IS NULL) AND (receiver_guardian_link_id IS NULL) AND (delivery_authorization_id IS NULL)))),
    CONSTRAINT deliveries_recipient_type_check CHECK (((recipient_type)::text = ANY ((ARRAY['apoderado'::character varying, 'tercero_autorizado'::character varying, 'retiro_subsidiario'::character varying])::text[]))),
    CONSTRAINT deliveries_status_check CHECK (((status)::text = ANY ((ARRAY['entregada'::character varying, 'anulada'::character varying])::text[]))),
    CONSTRAINT deliveries_subsidiary_fields_check CHECK (((((recipient_type)::text = 'retiro_subsidiario'::text) AND (subsidiary_justification IS NOT NULL) AND (length(btrim(subsidiary_justification)) >= 15) AND (representative_name IS NOT NULL) AND (length(btrim((representative_name)::text)) > 0) AND (representative_rut_ciphertext IS NOT NULL) AND (representative_rut_hmac IS NOT NULL) AND (representative_organization_id IS NOT NULL) AND (representative_signed_at IS NOT NULL)) OR (((recipient_type)::text <> 'retiro_subsidiario'::text) AND (subsidiary_justification IS NULL) AND (representative_name IS NULL) AND (representative_rut_ciphertext IS NULL) AND (representative_rut_hmac IS NULL) AND (representative_organization_id IS NULL) AND (representative_signed_at IS NULL)))),
    CONSTRAINT deliveries_void_fields_check CHECK (((((status)::text = 'entregada'::text) AND (voided_at IS NULL) AND (voided_by IS NULL) AND (void_approved_by IS NULL) AND (void_reason IS NULL)) OR (((status)::text = 'anulada'::text) AND (voided_at IS NOT NULL) AND (voided_by IS NOT NULL) AND (void_approved_by IS NOT NULL) AND (void_reason IS NOT NULL) AND (length(btrim((void_reason)::text)) > 0) AND (voided_by <> void_approved_by)))),
    CONSTRAINT delivery_recipient_snapshot_check CHECK (((recipient_name_snapshot IS NOT NULL) AND (length(btrim((recipient_name_snapshot)::text)) > 0)))
);


--
-- Name: deliveries_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.deliveries_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: deliveries_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.deliveries_id_seq OWNED BY public.deliveries.id;


--
-- Name: delivery_authorizations; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.delivery_authorizations (
    id bigint NOT NULL,
    campaign_registration_id bigint NOT NULL,
    authorizing_guardian_id bigint NOT NULL,
    method character varying(255) NOT NULL,
    authorized_person_name character varying(200) NOT NULL,
    code_hmac character(64),
    authorized_person_rut_ciphertext text NOT NULL,
    authorized_person_rut_hmac character(64) NOT NULL,
    failed_attempts smallint DEFAULT '0'::smallint NOT NULL,
    expires_at timestamp(0) with time zone,
    locked_at timestamp(0) with time zone,
    consumed_at timestamp(0) with time zone,
    documented_by bigint,
    documented_at timestamp(0) with time zone,
    documentation_reference character varying(500),
    issued_by bigint NOT NULL,
    revoked_at timestamp(0) with time zone,
    created_at timestamp(0) with time zone,
    updated_at timestamp(0) with time zone,
    CONSTRAINT delivery_authorization_attempts_check CHECK (((failed_attempts >= 0) AND (failed_attempts <= 5))),
    CONSTRAINT delivery_authorizations_method_check CHECK (((method)::text = ANY ((ARRAY['codigo_unico'::character varying, 'presencial'::character varying])::text[]))),
    CONSTRAINT delivery_authorizations_method_fields_check CHECK (((length(btrim((authorized_person_name)::text)) > 0) AND ((((method)::text = 'codigo_unico'::text) AND (expires_at IS NOT NULL) AND (documented_by IS NULL) AND (documented_at IS NULL) AND (((revoked_at IS NULL) AND (consumed_at IS NULL) AND (locked_at IS NULL) AND (code_hmac IS NOT NULL)) OR (((revoked_at IS NOT NULL) OR (consumed_at IS NOT NULL) OR (locked_at IS NOT NULL)) AND (code_hmac IS NULL)))) OR (((method)::text = 'presencial'::text) AND (code_hmac IS NULL) AND (expires_at IS NULL) AND (documented_by IS NOT NULL) AND (documented_at IS NOT NULL) AND (documentation_reference IS NOT NULL) AND (length(btrim((documentation_reference)::text)) > 0))) AND ((code_hmac IS NULL) OR (code_hmac ~ '^[0-9a-f]{64}$'::text)))),
    CONSTRAINT delivery_authorizations_person_rut_check CHECK (((authorized_person_rut_ciphertext IS NOT NULL) AND (authorized_person_rut_hmac ~ '^[0-9a-f]{64}$'::text)))
);


--
-- Name: delivery_authorizations_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.delivery_authorizations_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: delivery_authorizations_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.delivery_authorizations_id_seq OWNED BY public.delivery_authorizations.id;


--
-- Name: delivery_evidence; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.delivery_evidence (
    id bigint NOT NULL,
    delivery_id bigint NOT NULL,
    storage_key character varying(500) NOT NULL,
    sha256 character(64) NOT NULL,
    mime_type character varying(100) NOT NULL,
    size_bytes integer NOT NULL,
    uploaded_by bigint NOT NULL,
    created_at timestamp(0) with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    CONSTRAINT delivery_evidence_image_mime_check CHECK (((mime_type)::text = ANY ((ARRAY['image/jpeg'::character varying, 'image/png'::character varying, 'image/webp'::character varying])::text[]))),
    CONSTRAINT delivery_evidence_sha256_check CHECK ((sha256 ~ '^[0-9a-f]{64}$'::text)),
    CONSTRAINT delivery_evidence_size_check CHECK ((size_bytes > 0))
);


--
-- Name: delivery_evidence_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.delivery_evidence_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: delivery_evidence_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.delivery_evidence_id_seq OWNED BY public.delivery_evidence.id;


--
-- Name: delivery_items; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.delivery_items (
    id bigint NOT NULL,
    delivery_id bigint NOT NULL,
    campaign_registration_id bigint NOT NULL,
    toy_assignment_id bigint NOT NULL,
    quantity integer NOT NULL,
    toy_name_snapshot character varying(180) NOT NULL,
    toy_sku_snapshot character varying(64) NOT NULL,
    created_at timestamp(0) with time zone,
    updated_at timestamp(0) with time zone,
    CONSTRAINT delivery_item_quantity_check CHECK ((quantity > 0))
);


--
-- Name: delivery_items_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.delivery_items_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: delivery_items_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.delivery_items_id_seq OWNED BY public.delivery_items.id;


--
-- Name: delivery_points; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.delivery_points (
    id bigint NOT NULL,
    sector_id bigint NOT NULL,
    code character varying(40) NOT NULL,
    name character varying(160) NOT NULL,
    address character varying(255),
    is_active boolean DEFAULT true NOT NULL,
    created_at timestamp(0) with time zone,
    updated_at timestamp(0) with time zone
);


--
-- Name: delivery_points_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.delivery_points_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: delivery_points_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.delivery_points_id_seq OWNED BY public.delivery_points.id;


--
-- Name: delivery_receipts; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.delivery_receipts (
    id bigint NOT NULL,
    delivery_id bigint NOT NULL,
    receipt_uuid uuid NOT NULL,
    registration_code_snapshot character varying(32) NOT NULL,
    child_name_snapshot character varying(305) NOT NULL,
    recipient_name_snapshot character varying(200) NOT NULL,
    recipient_type character varying(255) NOT NULL,
    staff_name_snapshot character varying(200) NOT NULL,
    delivered_at timestamp(0) with time zone NOT NULL,
    items_snapshot jsonb NOT NULL,
    signature_storage_key text,
    signature_mime_type character varying(100),
    signature_sha256 character(64),
    created_by bigint NOT NULL,
    created_at timestamp(0) with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    CONSTRAINT delivery_receipts_recipient_type_check CHECK (((recipient_type)::text = ANY ((ARRAY['apoderado'::character varying, 'tercero_autorizado'::character varying, 'retiro_subsidiario'::character varying])::text[]))),
    CONSTRAINT delivery_receipts_sha256_check CHECK ((signature_sha256 ~ '^[0-9a-f]{64}$'::text)),
    CONSTRAINT delivery_receipts_signature_bundle_check CHECK ((num_nonnulls(signature_storage_key, signature_mime_type, signature_sha256) = ANY (ARRAY[0, 3]))),
    CONSTRAINT delivery_receipts_signature_mime_check CHECK (((signature_mime_type)::text = ANY ((ARRAY['image/png'::character varying, 'image/jpeg'::character varying])::text[]))),
    CONSTRAINT delivery_receipts_snapshot_check CHECK (((jsonb_typeof(items_snapshot) = 'array'::text) AND (jsonb_array_length(items_snapshot) > 0)))
);


--
-- Name: delivery_receipts_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.delivery_receipts_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: delivery_receipts_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.delivery_receipts_id_seq OWNED BY public.delivery_receipts.id;


--
-- Name: delivery_schedules; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.delivery_schedules (
    id bigint NOT NULL,
    campaign_id bigint NOT NULL,
    delivery_point_id bigint NOT NULL,
    delivery_date date NOT NULL,
    starts_at time(0) without time zone NOT NULL,
    ends_at time(0) without time zone NOT NULL,
    created_at timestamp(0) with time zone,
    updated_at timestamp(0) with time zone,
    CONSTRAINT delivery_schedules_ordered_hours CHECK ((ends_at > starts_at))
);


--
-- Name: delivery_schedules_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.delivery_schedules_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: delivery_schedules_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.delivery_schedules_id_seq OWNED BY public.delivery_schedules.id;


--
-- Name: failed_jobs; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.failed_jobs (
    id bigint NOT NULL,
    uuid character varying(255) NOT NULL,
    connection text NOT NULL,
    queue text NOT NULL,
    payload text NOT NULL,
    exception text NOT NULL,
    failed_at timestamp(0) without time zone DEFAULT CURRENT_TIMESTAMP NOT NULL
);


--
-- Name: failed_jobs_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.failed_jobs_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: failed_jobs_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.failed_jobs_id_seq OWNED BY public.failed_jobs.id;


--
-- Name: guardians; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.guardians (
    id bigint NOT NULL,
    first_name character varying(100) NOT NULL,
    last_name character varying(100) NOT NULL,
    second_last_name character varying(100),
    rut_ciphertext text,
    rut_hmac character(64),
    phone_ciphertext text,
    email_ciphertext text,
    is_active boolean DEFAULT true NOT NULL,
    created_at timestamp(0) with time zone,
    updated_at timestamp(0) with time zone,
    without_run boolean DEFAULT false NOT NULL,
    CONSTRAINT guardians_run_presence_check CHECK (((without_run = (rut_hmac IS NULL)) AND ((rut_hmac IS NULL) = (rut_ciphertext IS NULL)))),
    CONSTRAINT guardians_rut_hmac_check CHECK ((rut_hmac ~ '^[0-9a-f]{64}$'::text))
);


--
-- Name: guardians_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.guardians_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: guardians_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.guardians_id_seq OWNED BY public.guardians.id;


--
-- Name: institutional_admin_authorizations; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.institutional_admin_authorizations (
    id uuid NOT NULL,
    user_id bigint NOT NULL,
    operation character varying(16) NOT NULL,
    key_id character varying(64) NOT NULL,
    identity_reference character varying(100) NOT NULL,
    reason character varying(32) NOT NULL,
    payload_sha256 character(64) NOT NULL,
    issued_at timestamp(0) with time zone NOT NULL,
    authorization_expires_at timestamp(0) with time zone NOT NULL,
    consumed_at timestamp(0) with time zone NOT NULL
);


--
-- Name: inventory_balances; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.inventory_balances (
    id bigint NOT NULL,
    toy_id bigint NOT NULL,
    delivery_point_id bigint,
    on_hand_quantity bigint DEFAULT '0'::bigint NOT NULL,
    reserved_quantity bigint DEFAULT '0'::bigint NOT NULL,
    created_at timestamp(0) with time zone,
    updated_at timestamp(0) with time zone,
    minimum_quantity integer DEFAULT 0 NOT NULL,
    CONSTRAINT inventory_balance_quantities_check CHECK (((on_hand_quantity >= 0) AND (reserved_quantity >= 0) AND (reserved_quantity <= on_hand_quantity))),
    CONSTRAINT inventory_balances_central_unreserved CHECK (((delivery_point_id IS NOT NULL) OR (reserved_quantity = 0))),
    CONSTRAINT inventory_minimum_check CHECK ((minimum_quantity >= 0))
);


--
-- Name: inventory_balances_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.inventory_balances_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: inventory_balances_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.inventory_balances_id_seq OWNED BY public.inventory_balances.id;


--
-- Name: inventory_movements; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.inventory_movements (
    id bigint NOT NULL,
    inventory_balance_id bigint NOT NULL,
    movement_type character varying(255) NOT NULL,
    on_hand_delta bigint NOT NULL,
    reserved_delta bigint NOT NULL,
    on_hand_after bigint NOT NULL,
    reserved_after bigint NOT NULL,
    purchase_receipt_item_id bigint,
    toy_assignment_id bigint,
    delivery_id bigint,
    reversal_of_movement_id bigint,
    idempotency_key uuid NOT NULL,
    reason character varying(1000),
    created_by bigint NOT NULL,
    occurred_at timestamp(0) with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    CONSTRAINT inventory_movements_after_check CHECK ((reserved_after <= on_hand_after)),
    CONSTRAINT inventory_movements_delta_check CHECK (((on_hand_delta <> 0) OR (reserved_delta <> 0))),
    CONSTRAINT inventory_movements_movement_type_check CHECK (((movement_type)::text = ANY ((ARRAY['recepcion'::character varying, 'reserva'::character varying, 'liberacion_reserva'::character varying, 'entrega'::character varying, 'reversion_entrega'::character varying, 'ajuste'::character varying])::text[]))),
    CONSTRAINT inventory_movements_reason_check CHECK ((((movement_type)::text <> ALL ((ARRAY['ajuste'::character varying, 'reversion_entrega'::character varying])::text[])) OR ((reason IS NOT NULL) AND (length(btrim((reason)::text)) > 0)))),
    CONSTRAINT inventory_movements_source_check CHECK (((((movement_type)::text = 'recepcion'::text) AND (purchase_receipt_item_id IS NOT NULL) AND (toy_assignment_id IS NULL) AND (delivery_id IS NULL) AND (reversal_of_movement_id IS NULL)) OR (((movement_type)::text = ANY ((ARRAY['reserva'::character varying, 'liberacion_reserva'::character varying])::text[])) AND (toy_assignment_id IS NOT NULL) AND (purchase_receipt_item_id IS NULL) AND (delivery_id IS NULL) AND (reversal_of_movement_id IS NULL)) OR (((movement_type)::text = 'entrega'::text) AND (toy_assignment_id IS NOT NULL) AND (delivery_id IS NOT NULL) AND (purchase_receipt_item_id IS NULL) AND (reversal_of_movement_id IS NULL)) OR (((movement_type)::text = 'reversion_entrega'::text) AND (reversal_of_movement_id IS NOT NULL) AND (toy_assignment_id IS NOT NULL) AND (delivery_id IS NOT NULL) AND (purchase_receipt_item_id IS NULL)) OR (((movement_type)::text = 'ajuste'::text) AND (purchase_receipt_item_id IS NULL) AND (toy_assignment_id IS NULL) AND (delivery_id IS NULL) AND (reversal_of_movement_id IS NULL))))
);


--
-- Name: inventory_movements_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.inventory_movements_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: inventory_movements_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.inventory_movements_id_seq OWNED BY public.inventory_movements.id;


--
-- Name: job_batches; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.job_batches (
    id character varying(255) NOT NULL,
    name character varying(255) NOT NULL,
    total_jobs integer NOT NULL,
    pending_jobs integer NOT NULL,
    failed_jobs integer NOT NULL,
    failed_job_ids text NOT NULL,
    options text,
    cancelled_at integer,
    created_at integer NOT NULL,
    finished_at integer
);


--
-- Name: jobs; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.jobs (
    id bigint NOT NULL,
    queue character varying(255) NOT NULL,
    payload text NOT NULL,
    attempts smallint NOT NULL,
    reserved_at integer,
    available_at integer NOT NULL,
    created_at integer NOT NULL
);


--
-- Name: jobs_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.jobs_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: jobs_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.jobs_id_seq OWNED BY public.jobs.id;


--
-- Name: migrations; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.migrations (
    id integer NOT NULL,
    migration character varying(255) NOT NULL,
    batch integer NOT NULL
);


--
-- Name: migrations_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.migrations_id_seq
    AS integer
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: migrations_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.migrations_id_seq OWNED BY public.migrations.id;


--
-- Name: model_has_permissions; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.model_has_permissions (
    permission_id bigint NOT NULL,
    model_type character varying(255) NOT NULL,
    model_id bigint NOT NULL
);


--
-- Name: model_has_roles; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.model_has_roles (
    role_id bigint NOT NULL,
    model_type character varying(255) NOT NULL,
    model_id bigint NOT NULL
);


--
-- Name: municipal_registration_decisions; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.municipal_registration_decisions (
    id bigint NOT NULL,
    campaign_registration_id bigint NOT NULL,
    actor_id bigint NOT NULL,
    municipal_registration_match_id bigint,
    decision character varying(25) NOT NULL,
    reason text,
    decided_at timestamp(0) with time zone NOT NULL,
    CONSTRAINT municipal_decision_check CHECK ((((decision)::text = ANY ((ARRAY['validated'::character varying, 'observed'::character varying, 'distinct'::character varying, 'duplicate'::character varying])::text[])) AND (((decision)::text = 'validated'::text) OR (NULLIF(btrim(reason), ''::text) IS NOT NULL)) AND (((decision)::text = ANY ((ARRAY['distinct'::character varying, 'duplicate'::character varying])::text[])) = (municipal_registration_match_id IS NOT NULL))))
);


--
-- Name: municipal_registration_decisions_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.municipal_registration_decisions_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: municipal_registration_decisions_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.municipal_registration_decisions_id_seq OWNED BY public.municipal_registration_decisions.id;


--
-- Name: municipal_registration_matches; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.municipal_registration_matches (
    id bigint NOT NULL,
    campaign_registration_id bigint NOT NULL,
    candidate_child_id bigint NOT NULL,
    resolution character varying(12),
    CONSTRAINT municipal_match_resolution_check CHECK (((resolution)::text = ANY ((ARRAY['distinct'::character varying, 'duplicate'::character varying])::text[])))
);


--
-- Name: municipal_registration_matches_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.municipal_registration_matches_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: municipal_registration_matches_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.municipal_registration_matches_id_seq OWNED BY public.municipal_registration_matches.id;


--
-- Name: organization_memberships; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.organization_memberships (
    id bigint NOT NULL,
    organization_id bigint NOT NULL,
    user_id bigint NOT NULL,
    granted_by bigint NOT NULL,
    granted_at timestamp(0) with time zone NOT NULL,
    revoked_by bigint,
    revoked_at timestamp(0) with time zone,
    CONSTRAINT organization_memberships_revocation_check CHECK ((((revoked_at IS NULL) = (revoked_by IS NULL)) AND ((revoked_at IS NULL) OR (revoked_at >= granted_at))))
);


--
-- Name: organization_memberships_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.organization_memberships_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: organization_memberships_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.organization_memberships_id_seq OWNED BY public.organization_memberships.id;


--
-- Name: organizations; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.organizations (
    id bigint NOT NULL,
    sector_id bigint NOT NULL,
    name character varying(160) NOT NULL,
    type character varying(32) NOT NULL,
    is_active boolean DEFAULT true NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    CONSTRAINT organizations_type_check CHECK (((type)::text = ANY ((ARRAY['junta_vecinos'::character varying, 'jardin_infantil'::character varying, 'otra'::character varying])::text[])))
);


--
-- Name: organizations_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.organizations_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: organizations_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.organizations_id_seq OWNED BY public.organizations.id;


--
-- Name: password_reset_tokens; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.password_reset_tokens (
    email character varying(255) NOT NULL,
    token character varying(255) NOT NULL,
    created_at timestamp(0) without time zone
);


--
-- Name: permissions; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.permissions (
    id bigint NOT NULL,
    name character varying(255) NOT NULL,
    guard_name character varying(255) NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: permissions_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.permissions_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: permissions_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.permissions_id_seq OWNED BY public.permissions.id;


--
-- Name: purchase_items; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.purchase_items (
    id bigint NOT NULL,
    purchase_id bigint NOT NULL,
    toy_id bigint NOT NULL,
    ordered_quantity integer NOT NULL,
    received_quantity integer DEFAULT 0 NOT NULL,
    unit_net_price_clp bigint NOT NULL,
    vat_rate_basis_points smallint DEFAULT '1900'::smallint NOT NULL,
    unit_vat_clp bigint NOT NULL,
    unit_total_clp bigint NOT NULL,
    created_at timestamp(0) with time zone,
    updated_at timestamp(0) with time zone,
    price_basis character varying(255) DEFAULT 'net'::character varying NOT NULL,
    CONSTRAINT purchase_item_money_check CHECK ((((unit_net_price_clp >= 0) AND (unit_net_price_clp <= '900000000000000'::bigint)) AND (vat_rate_basis_points = 1900) AND ((unit_vat_clp >= 0) AND (unit_vat_clp <= '171000000000000'::bigint)) AND ((unit_total_clp >= 0) AND (unit_total_clp <= '1071000000000000'::bigint)) AND (unit_total_clp = (unit_net_price_clp + unit_vat_clp)))),
    CONSTRAINT purchase_item_quantities_check CHECK (((ordered_quantity > 0) AND ((received_quantity >= 0) AND (received_quantity <= ordered_quantity)))),
    CONSTRAINT purchase_item_vat_check CHECK (((((price_basis)::text = 'net'::text) AND ((unit_vat_clp)::numeric = round((((unit_net_price_clp)::numeric * (vat_rate_basis_points)::numeric) / (10000)::numeric)))) OR (((price_basis)::text = 'gross'::text) AND ((unit_net_price_clp)::numeric = round((((unit_total_clp)::numeric * (10000)::numeric) / ((10000 + vat_rate_basis_points))::numeric)))))),
    CONSTRAINT purchase_items_price_basis_check CHECK (((price_basis)::text = ANY ((ARRAY['net'::character varying, 'gross'::character varying])::text[])))
);


--
-- Name: purchase_items_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.purchase_items_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: purchase_items_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.purchase_items_id_seq OWNED BY public.purchase_items.id;


--
-- Name: purchase_receipt_items; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.purchase_receipt_items (
    id bigint NOT NULL,
    purchase_receipt_id bigint NOT NULL,
    purchase_item_id bigint NOT NULL,
    purchase_id bigint NOT NULL,
    quantity integer NOT NULL,
    posted_at timestamp(0) with time zone,
    created_at timestamp(0) with time zone,
    updated_at timestamp(0) with time zone,
    CONSTRAINT purchase_receipt_item_quantity_check CHECK ((quantity > 0))
);


--
-- Name: purchase_receipt_items_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.purchase_receipt_items_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: purchase_receipt_items_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.purchase_receipt_items_id_seq OWNED BY public.purchase_receipt_items.id;


--
-- Name: purchase_receipts; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.purchase_receipts (
    id bigint NOT NULL,
    purchase_id bigint NOT NULL,
    delivery_point_id bigint NOT NULL,
    received_by bigint NOT NULL,
    document_reference character varying(100),
    received_at timestamp(0) with time zone NOT NULL,
    created_at timestamp(0) with time zone,
    updated_at timestamp(0) with time zone
);


--
-- Name: purchase_receipts_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.purchase_receipts_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: purchase_receipts_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.purchase_receipts_id_seq OWNED BY public.purchase_receipts.id;


--
-- Name: purchases; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.purchases (
    id bigint NOT NULL,
    campaign_id bigint NOT NULL,
    supplier_id bigint NOT NULL,
    created_by bigint NOT NULL,
    document_reference character varying(100),
    ordered_on date,
    status character varying(255) DEFAULT 'borrador'::character varying NOT NULL,
    notes text,
    created_at timestamp(0) with time zone,
    updated_at timestamp(0) with time zone,
    CONSTRAINT purchases_status_check CHECK (((status)::text = ANY ((ARRAY['borrador'::character varying, 'ordenada'::character varying, 'recepcion_parcial'::character varying, 'recibida'::character varying, 'anulada'::character varying])::text[])))
);


--
-- Name: purchases_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.purchases_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: purchases_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.purchases_id_seq OWNED BY public.purchases.id;


--
-- Name: registration_rejection_requests; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.registration_rejection_requests (
    id bigint NOT NULL,
    campaign_registration_id bigint NOT NULL,
    requester_id bigint NOT NULL,
    reason text NOT NULL,
    status character varying(10) DEFAULT 'pendiente'::character varying NOT NULL,
    requested_at timestamp(0) with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    reviewer_id bigint,
    resolved_at timestamp(0) with time zone,
    justification text,
    CONSTRAINT rejection_decision_integrity CHECK (((((status)::text = 'pendiente'::text) AND (reviewer_id IS NULL) AND (resolved_at IS NULL) AND (justification IS NULL)) OR (((status)::text = ANY ((ARRAY['aprobada'::character varying, 'denegada'::character varying])::text[])) AND (reviewer_id IS NOT NULL) AND (reviewer_id <> requester_id) AND (resolved_at IS NOT NULL) AND (resolved_at >= requested_at) AND (justification IS NOT NULL) AND (btrim(justification) <> ''::text)))),
    CONSTRAINT rejection_reason_present CHECK ((btrim(reason) <> ''::text))
);


--
-- Name: registration_rejection_requests_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.registration_rejection_requests_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: registration_rejection_requests_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.registration_rejection_requests_id_seq OWNED BY public.registration_rejection_requests.id;


--
-- Name: role_has_permissions; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.role_has_permissions (
    permission_id bigint NOT NULL,
    role_id bigint NOT NULL
);


--
-- Name: roles; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.roles (
    id bigint NOT NULL,
    name character varying(255) NOT NULL,
    guard_name character varying(255) NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: roles_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.roles_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: roles_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.roles_id_seq OWNED BY public.roles.id;


--
-- Name: sectors; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.sectors (
    id bigint NOT NULL,
    code character varying(40) NOT NULL,
    name character varying(120) NOT NULL,
    is_active boolean DEFAULT true NOT NULL,
    created_at timestamp(0) with time zone,
    updated_at timestamp(0) with time zone
);


--
-- Name: sectors_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.sectors_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: sectors_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.sectors_id_seq OWNED BY public.sectors.id;


--
-- Name: sessions; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.sessions (
    id character varying(255) NOT NULL,
    user_id bigint,
    ip_address character varying(45),
    user_agent text,
    payload text NOT NULL,
    last_activity integer NOT NULL
);


--
-- Name: suppliers; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.suppliers (
    id bigint NOT NULL,
    legal_name character varying(180) NOT NULL,
    rut_ciphertext text,
    rut_hmac character(64),
    contact_email_ciphertext text,
    contact_phone_ciphertext text,
    is_active boolean DEFAULT true NOT NULL,
    created_at timestamp(0) with time zone,
    updated_at timestamp(0) with time zone,
    CONSTRAINT suppliers_rut_hmac_check CHECK (((rut_hmac IS NULL) OR (rut_hmac ~ '^[0-9a-f]{64}$'::text))),
    CONSTRAINT suppliers_rut_pair_check CHECK (((rut_ciphertext IS NULL) = (rut_hmac IS NULL)))
);


--
-- Name: suppliers_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.suppliers_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: suppliers_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.suppliers_id_seq OWNED BY public.suppliers.id;


--
-- Name: toy_assignments; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.toy_assignments (
    id bigint NOT NULL,
    campaign_registration_id bigint NOT NULL,
    delivery_point_id bigint NOT NULL,
    inventory_balance_id bigint NOT NULL,
    quantity integer NOT NULL,
    status character varying(255) DEFAULT 'reservado'::character varying NOT NULL,
    assigned_by bigint NOT NULL,
    cancelled_by bigint,
    reserved_at timestamp(0) with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    cancelled_at timestamp(0) with time zone,
    cancellation_reason character varying(500),
    delivered_at timestamp(0) with time zone,
    created_at timestamp(0) with time zone,
    updated_at timestamp(0) with time zone,
    CONSTRAINT toy_assignment_cancel_check CHECK (((((status)::text = 'cancelado'::text) AND (cancelled_at IS NOT NULL) AND (cancelled_by IS NOT NULL) AND (cancellation_reason IS NOT NULL) AND (length(btrim((cancellation_reason)::text)) > 0)) OR (((status)::text <> 'cancelado'::text) AND (cancelled_at IS NULL) AND (cancelled_by IS NULL) AND (cancellation_reason IS NULL)))),
    CONSTRAINT toy_assignment_quantity_check CHECK ((quantity > 0)),
    CONSTRAINT toy_assignments_status_check CHECK (((status)::text = ANY ((ARRAY['reservado'::character varying, 'entregado'::character varying, 'cancelado'::character varying])::text[])))
);


--
-- Name: toy_assignments_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.toy_assignments_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: toy_assignments_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.toy_assignments_id_seq OWNED BY public.toy_assignments.id;


--
-- Name: toy_categories; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.toy_categories (
    id bigint NOT NULL,
    parent_id bigint,
    name character varying(120) NOT NULL,
    description character varying(500),
    is_active boolean DEFAULT true NOT NULL,
    created_at timestamp(0) with time zone,
    updated_at timestamp(0) with time zone
);


--
-- Name: toy_categories_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.toy_categories_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: toy_categories_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.toy_categories_id_seq OWNED BY public.toy_categories.id;


--
-- Name: toys; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.toys (
    id bigint NOT NULL,
    toy_category_id bigint,
    sku character varying(64) NOT NULL,
    name character varying(180) NOT NULL,
    description character varying(1000),
    recommended_age_min smallint,
    recommended_age_max smallint,
    is_active boolean DEFAULT true NOT NULL,
    created_at timestamp(0) with time zone,
    updated_at timestamp(0) with time zone,
    recommended_sex character varying(255) DEFAULT 'unisex'::character varying NOT NULL,
    unit_cost numeric(12,2),
    photo_path character varying(255),
    CONSTRAINT toy_age_range_check CHECK ((((recommended_age_min IS NULL) OR ((recommended_age_min >= 1) AND (recommended_age_min <= 10))) AND ((recommended_age_max IS NULL) OR ((recommended_age_max >= 1) AND (recommended_age_max <= 10))) AND ((recommended_age_min IS NULL) OR (recommended_age_max IS NULL) OR (recommended_age_max >= recommended_age_min)))),
    CONSTRAINT toys_recommended_sex_check CHECK (((recommended_sex)::text = ANY ((ARRAY['unisex'::character varying, 'F'::character varying, 'M'::character varying])::text[]))),
    CONSTRAINT toys_unit_cost_check CHECK ((unit_cost >= (0)::numeric))
);


--
-- Name: toys_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.toys_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: toys_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.toys_id_seq OWNED BY public.toys.id;


--
-- Name: user_activation_approvals; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.user_activation_approvals (
    id bigint NOT NULL,
    user_id bigint NOT NULL,
    approved_by bigint,
    identity_fingerprint character(64) NOT NULL,
    reference character varying(100),
    expires_at timestamp(0) with time zone NOT NULL,
    revoked_at timestamp(0) with time zone,
    created_at timestamp(0) with time zone,
    updated_at timestamp(0) with time zone,
    institutional_authorization_id uuid,
    CONSTRAINT user_activation_approval_approver_check CHECK (((approved_by IS NULL) <> (institutional_authorization_id IS NULL)))
);


--
-- Name: user_activation_approvals_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.user_activation_approvals_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: user_activation_approvals_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.user_activation_approvals_id_seq OWNED BY public.user_activation_approvals.id;


--
-- Name: users; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.users (
    id bigint NOT NULL,
    name character varying(255) NOT NULL,
    email character varying(255) NOT NULL,
    email_verified_at timestamp(0) without time zone,
    password character varying(255) NOT NULL,
    remember_token character varying(100),
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    is_active boolean DEFAULT false NOT NULL,
    activation_review_required boolean DEFAULT false NOT NULL,
    session_generation bigint DEFAULT '0'::bigint NOT NULL,
    delivery_point_id bigint,
    deleted_at timestamp(0) with time zone,
    must_change_password boolean DEFAULT false NOT NULL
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
-- Name: activity_logs id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.activity_logs ALTER COLUMN id SET DEFAULT nextval('public.activity_logs_id_seq'::regclass);


--
-- Name: campaign_registrations id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.campaign_registrations ALTER COLUMN id SET DEFAULT nextval('public.campaign_registrations_id_seq'::regclass);


--
-- Name: campaigns id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.campaigns ALTER COLUMN id SET DEFAULT nextval('public.campaigns_id_seq'::regclass);


--
-- Name: child_guardians id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.child_guardians ALTER COLUMN id SET DEFAULT nextval('public.child_guardians_id_seq'::regclass);


--
-- Name: children id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.children ALTER COLUMN id SET DEFAULT nextval('public.children_id_seq'::regclass);


--
-- Name: deliveries id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.deliveries ALTER COLUMN id SET DEFAULT nextval('public.deliveries_id_seq'::regclass);


--
-- Name: delivery_authorizations id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.delivery_authorizations ALTER COLUMN id SET DEFAULT nextval('public.delivery_authorizations_id_seq'::regclass);


--
-- Name: delivery_evidence id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.delivery_evidence ALTER COLUMN id SET DEFAULT nextval('public.delivery_evidence_id_seq'::regclass);


--
-- Name: delivery_items id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.delivery_items ALTER COLUMN id SET DEFAULT nextval('public.delivery_items_id_seq'::regclass);


--
-- Name: delivery_points id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.delivery_points ALTER COLUMN id SET DEFAULT nextval('public.delivery_points_id_seq'::regclass);


--
-- Name: delivery_receipts id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.delivery_receipts ALTER COLUMN id SET DEFAULT nextval('public.delivery_receipts_id_seq'::regclass);


--
-- Name: delivery_schedules id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.delivery_schedules ALTER COLUMN id SET DEFAULT nextval('public.delivery_schedules_id_seq'::regclass);


--
-- Name: failed_jobs id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.failed_jobs ALTER COLUMN id SET DEFAULT nextval('public.failed_jobs_id_seq'::regclass);


--
-- Name: guardians id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.guardians ALTER COLUMN id SET DEFAULT nextval('public.guardians_id_seq'::regclass);


--
-- Name: inventory_balances id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.inventory_balances ALTER COLUMN id SET DEFAULT nextval('public.inventory_balances_id_seq'::regclass);


--
-- Name: inventory_movements id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.inventory_movements ALTER COLUMN id SET DEFAULT nextval('public.inventory_movements_id_seq'::regclass);


--
-- Name: jobs id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.jobs ALTER COLUMN id SET DEFAULT nextval('public.jobs_id_seq'::regclass);


--
-- Name: migrations id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.migrations ALTER COLUMN id SET DEFAULT nextval('public.migrations_id_seq'::regclass);


--
-- Name: municipal_registration_decisions id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.municipal_registration_decisions ALTER COLUMN id SET DEFAULT nextval('public.municipal_registration_decisions_id_seq'::regclass);


--
-- Name: municipal_registration_matches id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.municipal_registration_matches ALTER COLUMN id SET DEFAULT nextval('public.municipal_registration_matches_id_seq'::regclass);


--
-- Name: organization_memberships id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.organization_memberships ALTER COLUMN id SET DEFAULT nextval('public.organization_memberships_id_seq'::regclass);


--
-- Name: organizations id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.organizations ALTER COLUMN id SET DEFAULT nextval('public.organizations_id_seq'::regclass);


--
-- Name: permissions id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.permissions ALTER COLUMN id SET DEFAULT nextval('public.permissions_id_seq'::regclass);


--
-- Name: purchase_items id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.purchase_items ALTER COLUMN id SET DEFAULT nextval('public.purchase_items_id_seq'::regclass);


--
-- Name: purchase_receipt_items id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.purchase_receipt_items ALTER COLUMN id SET DEFAULT nextval('public.purchase_receipt_items_id_seq'::regclass);


--
-- Name: purchase_receipts id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.purchase_receipts ALTER COLUMN id SET DEFAULT nextval('public.purchase_receipts_id_seq'::regclass);


--
-- Name: purchases id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.purchases ALTER COLUMN id SET DEFAULT nextval('public.purchases_id_seq'::regclass);


--
-- Name: registration_rejection_requests id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.registration_rejection_requests ALTER COLUMN id SET DEFAULT nextval('public.registration_rejection_requests_id_seq'::regclass);


--
-- Name: roles id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.roles ALTER COLUMN id SET DEFAULT nextval('public.roles_id_seq'::regclass);


--
-- Name: sectors id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.sectors ALTER COLUMN id SET DEFAULT nextval('public.sectors_id_seq'::regclass);


--
-- Name: suppliers id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.suppliers ALTER COLUMN id SET DEFAULT nextval('public.suppliers_id_seq'::regclass);


--
-- Name: toy_assignments id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.toy_assignments ALTER COLUMN id SET DEFAULT nextval('public.toy_assignments_id_seq'::regclass);


--
-- Name: toy_categories id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.toy_categories ALTER COLUMN id SET DEFAULT nextval('public.toy_categories_id_seq'::regclass);


--
-- Name: toys id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.toys ALTER COLUMN id SET DEFAULT nextval('public.toys_id_seq'::regclass);


--
-- Name: user_activation_approvals id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.user_activation_approvals ALTER COLUMN id SET DEFAULT nextval('public.user_activation_approvals_id_seq'::regclass);


--
-- Name: users id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.users ALTER COLUMN id SET DEFAULT nextval('public.users_id_seq'::regclass);


--
-- Name: activity_logs activity_logs_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.activity_logs
    ADD CONSTRAINT activity_logs_pkey PRIMARY KEY (id);


--
-- Name: administration_installation administration_installation_installation_id_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.administration_installation
    ADD CONSTRAINT administration_installation_installation_id_unique UNIQUE (installation_id);


--
-- Name: administration_installation administration_installation_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.administration_installation
    ADD CONSTRAINT administration_installation_pkey PRIMARY KEY (singleton);


--
-- Name: cache_locks cache_locks_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.cache_locks
    ADD CONSTRAINT cache_locks_pkey PRIMARY KEY (key);


--
-- Name: cache cache_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.cache
    ADD CONSTRAINT cache_pkey PRIMARY KEY (key);


--
-- Name: campaign_code_counters campaign_code_counters_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.campaign_code_counters
    ADD CONSTRAINT campaign_code_counters_pkey PRIMARY KEY (campaign_id);


--
-- Name: campaign_effective_awards campaign_effective_awards_delivery_id_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.campaign_effective_awards
    ADD CONSTRAINT campaign_effective_awards_delivery_id_unique UNIQUE (delivery_id);


--
-- Name: campaign_effective_awards campaign_effective_awards_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.campaign_effective_awards
    ADD CONSTRAINT campaign_effective_awards_pkey PRIMARY KEY (campaign_id, child_id);


--
-- Name: campaign_registrations campaign_registrations_campaign_id_child_id_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.campaign_registrations
    ADD CONSTRAINT campaign_registrations_campaign_id_child_id_unique UNIQUE (campaign_id, child_id);


--
-- Name: campaign_registrations campaign_registrations_campaign_id_sequence_number_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.campaign_registrations
    ADD CONSTRAINT campaign_registrations_campaign_id_sequence_number_unique UNIQUE (campaign_id, sequence_number);


--
-- Name: campaign_registrations campaign_registrations_code_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.campaign_registrations
    ADD CONSTRAINT campaign_registrations_code_unique UNIQUE (code);


--
-- Name: campaign_registrations campaign_registrations_id_child_id_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.campaign_registrations
    ADD CONSTRAINT campaign_registrations_id_child_id_unique UNIQUE (id, child_id);


--
-- Name: campaign_registrations campaign_registrations_id_delivery_point_id_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.campaign_registrations
    ADD CONSTRAINT campaign_registrations_id_delivery_point_id_unique UNIQUE (id, delivery_point_id);


--
-- Name: campaign_registrations campaign_registrations_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.campaign_registrations
    ADD CONSTRAINT campaign_registrations_pkey PRIMARY KEY (id);


--
-- Name: campaigns campaigns_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.campaigns
    ADD CONSTRAINT campaigns_pkey PRIMARY KEY (id);


--
-- Name: campaigns campaigns_year_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.campaigns
    ADD CONSTRAINT campaigns_year_unique UNIQUE (year);


--
-- Name: child_guardians child_guardians_id_child_id_guardian_id_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.child_guardians
    ADD CONSTRAINT child_guardians_id_child_id_guardian_id_unique UNIQUE (id, child_id, guardian_id);


--
-- Name: child_guardians child_guardians_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.child_guardians
    ADD CONSTRAINT child_guardians_pkey PRIMARY KEY (id);


--
-- Name: children children_id_birth_date_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.children
    ADD CONSTRAINT children_id_birth_date_unique UNIQUE (id, birth_date);


--
-- Name: children children_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.children
    ADD CONSTRAINT children_pkey PRIMARY KEY (id);


--
-- Name: deliveries deliveries_delivery_authorization_id_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.deliveries
    ADD CONSTRAINT deliveries_delivery_authorization_id_unique UNIQUE (delivery_authorization_id);


--
-- Name: deliveries deliveries_id_campaign_registration_id_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.deliveries
    ADD CONSTRAINT deliveries_id_campaign_registration_id_unique UNIQUE (id, campaign_registration_id);


--
-- Name: deliveries deliveries_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.deliveries
    ADD CONSTRAINT deliveries_pkey PRIMARY KEY (id);


--
-- Name: delivery_authorizations delivery_authorizations_code_hmac_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.delivery_authorizations
    ADD CONSTRAINT delivery_authorizations_code_hmac_unique UNIQUE (code_hmac);


--
-- Name: delivery_authorizations delivery_authorizations_id_campaign_registration_id_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.delivery_authorizations
    ADD CONSTRAINT delivery_authorizations_id_campaign_registration_id_unique UNIQUE (id, campaign_registration_id);


--
-- Name: delivery_authorizations delivery_authorizations_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.delivery_authorizations
    ADD CONSTRAINT delivery_authorizations_pkey PRIMARY KEY (id);


--
-- Name: delivery_evidence delivery_evidence_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.delivery_evidence
    ADD CONSTRAINT delivery_evidence_pkey PRIMARY KEY (id);


--
-- Name: delivery_evidence delivery_evidence_storage_key_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.delivery_evidence
    ADD CONSTRAINT delivery_evidence_storage_key_unique UNIQUE (storage_key);


--
-- Name: delivery_items delivery_items_delivery_id_toy_assignment_id_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.delivery_items
    ADD CONSTRAINT delivery_items_delivery_id_toy_assignment_id_unique UNIQUE (delivery_id, toy_assignment_id);


--
-- Name: delivery_items delivery_items_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.delivery_items
    ADD CONSTRAINT delivery_items_pkey PRIMARY KEY (id);


--
-- Name: delivery_points delivery_points_code_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.delivery_points
    ADD CONSTRAINT delivery_points_code_unique UNIQUE (code);


--
-- Name: delivery_points delivery_points_id_sector_id_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.delivery_points
    ADD CONSTRAINT delivery_points_id_sector_id_unique UNIQUE (id, sector_id);


--
-- Name: delivery_points delivery_points_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.delivery_points
    ADD CONSTRAINT delivery_points_pkey PRIMARY KEY (id);


--
-- Name: delivery_points delivery_points_sector_id_name_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.delivery_points
    ADD CONSTRAINT delivery_points_sector_id_name_unique UNIQUE (sector_id, name);


--
-- Name: delivery_receipts delivery_receipts_delivery_id_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.delivery_receipts
    ADD CONSTRAINT delivery_receipts_delivery_id_unique UNIQUE (delivery_id);


--
-- Name: delivery_receipts delivery_receipts_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.delivery_receipts
    ADD CONSTRAINT delivery_receipts_pkey PRIMARY KEY (id);


--
-- Name: delivery_receipts delivery_receipts_receipt_uuid_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.delivery_receipts
    ADD CONSTRAINT delivery_receipts_receipt_uuid_unique UNIQUE (receipt_uuid);


--
-- Name: delivery_schedules delivery_schedules_campaign_id_delivery_point_id_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.delivery_schedules
    ADD CONSTRAINT delivery_schedules_campaign_id_delivery_point_id_unique UNIQUE (campaign_id, delivery_point_id);


--
-- Name: delivery_schedules delivery_schedules_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.delivery_schedules
    ADD CONSTRAINT delivery_schedules_pkey PRIMARY KEY (id);


--
-- Name: failed_jobs failed_jobs_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.failed_jobs
    ADD CONSTRAINT failed_jobs_pkey PRIMARY KEY (id);


--
-- Name: failed_jobs failed_jobs_uuid_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.failed_jobs
    ADD CONSTRAINT failed_jobs_uuid_unique UNIQUE (uuid);


--
-- Name: guardians guardians_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.guardians
    ADD CONSTRAINT guardians_pkey PRIMARY KEY (id);


--
-- Name: guardians guardians_rut_hmac_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.guardians
    ADD CONSTRAINT guardians_rut_hmac_unique UNIQUE (rut_hmac);


--
-- Name: institutional_admin_authorizations institutional_admin_authorizations_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.institutional_admin_authorizations
    ADD CONSTRAINT institutional_admin_authorizations_pkey PRIMARY KEY (id);


--
-- Name: inventory_balances inventory_balances_id_delivery_point_id_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.inventory_balances
    ADD CONSTRAINT inventory_balances_id_delivery_point_id_unique UNIQUE (id, delivery_point_id);


--
-- Name: inventory_balances inventory_balances_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.inventory_balances
    ADD CONSTRAINT inventory_balances_pkey PRIMARY KEY (id);


--
-- Name: inventory_balances inventory_balances_toy_id_delivery_point_id_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.inventory_balances
    ADD CONSTRAINT inventory_balances_toy_id_delivery_point_id_unique UNIQUE (toy_id, delivery_point_id);


--
-- Name: inventory_movements inventory_movements_idempotency_key_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.inventory_movements
    ADD CONSTRAINT inventory_movements_idempotency_key_unique UNIQUE (idempotency_key);


--
-- Name: inventory_movements inventory_movements_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.inventory_movements
    ADD CONSTRAINT inventory_movements_pkey PRIMARY KEY (id);


--
-- Name: inventory_movements inventory_movements_purchase_receipt_item_id_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.inventory_movements
    ADD CONSTRAINT inventory_movements_purchase_receipt_item_id_unique UNIQUE (purchase_receipt_item_id);


--
-- Name: inventory_movements inventory_movements_reversal_of_movement_id_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.inventory_movements
    ADD CONSTRAINT inventory_movements_reversal_of_movement_id_unique UNIQUE (reversal_of_movement_id);


--
-- Name: inventory_movements inventory_movements_reversal_source_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.inventory_movements
    ADD CONSTRAINT inventory_movements_reversal_source_unique UNIQUE (id, inventory_balance_id, toy_assignment_id, delivery_id);


--
-- Name: job_batches job_batches_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.job_batches
    ADD CONSTRAINT job_batches_pkey PRIMARY KEY (id);


--
-- Name: jobs jobs_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.jobs
    ADD CONSTRAINT jobs_pkey PRIMARY KEY (id);


--
-- Name: migrations migrations_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.migrations
    ADD CONSTRAINT migrations_pkey PRIMARY KEY (id);


--
-- Name: model_has_permissions model_has_permissions_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.model_has_permissions
    ADD CONSTRAINT model_has_permissions_pkey PRIMARY KEY (permission_id, model_id, model_type);


--
-- Name: model_has_roles model_has_roles_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.model_has_roles
    ADD CONSTRAINT model_has_roles_pkey PRIMARY KEY (role_id, model_id, model_type);


--
-- Name: municipal_registration_decisions municipal_registration_decisions_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.municipal_registration_decisions
    ADD CONSTRAINT municipal_registration_decisions_pkey PRIMARY KEY (id);


--
-- Name: municipal_registration_matches municipal_registration_match_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.municipal_registration_matches
    ADD CONSTRAINT municipal_registration_match_unique UNIQUE (campaign_registration_id, candidate_child_id);


--
-- Name: municipal_registration_matches municipal_registration_matches_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.municipal_registration_matches
    ADD CONSTRAINT municipal_registration_matches_pkey PRIMARY KEY (id);


--
-- Name: organization_memberships organization_memberships_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.organization_memberships
    ADD CONSTRAINT organization_memberships_pkey PRIMARY KEY (id);


--
-- Name: organizations organizations_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.organizations
    ADD CONSTRAINT organizations_pkey PRIMARY KEY (id);


--
-- Name: password_reset_tokens password_reset_tokens_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.password_reset_tokens
    ADD CONSTRAINT password_reset_tokens_pkey PRIMARY KEY (email);


--
-- Name: permissions permissions_name_guard_name_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.permissions
    ADD CONSTRAINT permissions_name_guard_name_unique UNIQUE (name, guard_name);


--
-- Name: permissions permissions_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.permissions
    ADD CONSTRAINT permissions_pkey PRIMARY KEY (id);


--
-- Name: purchase_items purchase_items_id_purchase_id_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.purchase_items
    ADD CONSTRAINT purchase_items_id_purchase_id_unique UNIQUE (id, purchase_id);


--
-- Name: purchase_items purchase_items_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.purchase_items
    ADD CONSTRAINT purchase_items_pkey PRIMARY KEY (id);


--
-- Name: purchase_items purchase_items_purchase_id_toy_id_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.purchase_items
    ADD CONSTRAINT purchase_items_purchase_id_toy_id_unique UNIQUE (purchase_id, toy_id);


--
-- Name: purchase_receipt_items purchase_receipt_items_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.purchase_receipt_items
    ADD CONSTRAINT purchase_receipt_items_pkey PRIMARY KEY (id);


--
-- Name: purchase_receipt_items purchase_receipt_items_purchase_receipt_id_purchase_item_id_uni; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.purchase_receipt_items
    ADD CONSTRAINT purchase_receipt_items_purchase_receipt_id_purchase_item_id_uni UNIQUE (purchase_receipt_id, purchase_item_id);


--
-- Name: purchase_receipts purchase_receipts_id_purchase_id_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.purchase_receipts
    ADD CONSTRAINT purchase_receipts_id_purchase_id_unique UNIQUE (id, purchase_id);


--
-- Name: purchase_receipts purchase_receipts_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.purchase_receipts
    ADD CONSTRAINT purchase_receipts_pkey PRIMARY KEY (id);


--
-- Name: purchases purchases_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.purchases
    ADD CONSTRAINT purchases_pkey PRIMARY KEY (id);


--
-- Name: registration_rejection_requests registration_rejection_requests_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.registration_rejection_requests
    ADD CONSTRAINT registration_rejection_requests_pkey PRIMARY KEY (id);


--
-- Name: role_has_permissions role_has_permissions_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.role_has_permissions
    ADD CONSTRAINT role_has_permissions_pkey PRIMARY KEY (permission_id, role_id);


--
-- Name: roles roles_name_guard_name_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.roles
    ADD CONSTRAINT roles_name_guard_name_unique UNIQUE (name, guard_name);


--
-- Name: roles roles_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.roles
    ADD CONSTRAINT roles_pkey PRIMARY KEY (id);


--
-- Name: sectors sectors_code_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.sectors
    ADD CONSTRAINT sectors_code_unique UNIQUE (code);


--
-- Name: sectors sectors_name_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.sectors
    ADD CONSTRAINT sectors_name_unique UNIQUE (name);


--
-- Name: sectors sectors_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.sectors
    ADD CONSTRAINT sectors_pkey PRIMARY KEY (id);


--
-- Name: sessions sessions_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.sessions
    ADD CONSTRAINT sessions_pkey PRIMARY KEY (id);


--
-- Name: suppliers suppliers_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.suppliers
    ADD CONSTRAINT suppliers_pkey PRIMARY KEY (id);


--
-- Name: suppliers suppliers_rut_hmac_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.suppliers
    ADD CONSTRAINT suppliers_rut_hmac_unique UNIQUE (rut_hmac);


--
-- Name: toy_assignments toy_assignments_id_campaign_registration_id_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.toy_assignments
    ADD CONSTRAINT toy_assignments_id_campaign_registration_id_unique UNIQUE (id, campaign_registration_id);


--
-- Name: toy_assignments toy_assignments_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.toy_assignments
    ADD CONSTRAINT toy_assignments_pkey PRIMARY KEY (id);


--
-- Name: toy_categories toy_categories_parent_id_name_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.toy_categories
    ADD CONSTRAINT toy_categories_parent_id_name_unique UNIQUE (parent_id, name);


--
-- Name: toy_categories toy_categories_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.toy_categories
    ADD CONSTRAINT toy_categories_pkey PRIMARY KEY (id);


--
-- Name: toys toys_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.toys
    ADD CONSTRAINT toys_pkey PRIMARY KEY (id);


--
-- Name: toys toys_sku_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.toys
    ADD CONSTRAINT toys_sku_unique UNIQUE (sku);


--
-- Name: user_activation_approvals user_activation_approvals_institutional_authorization_id_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.user_activation_approvals
    ADD CONSTRAINT user_activation_approvals_institutional_authorization_id_unique UNIQUE (institutional_authorization_id);


--
-- Name: user_activation_approvals user_activation_approvals_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.user_activation_approvals
    ADD CONSTRAINT user_activation_approvals_pkey PRIMARY KEY (id);


--
-- Name: users users_email_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.users
    ADD CONSTRAINT users_email_unique UNIQUE (email);


--
-- Name: users users_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.users
    ADD CONSTRAINT users_pkey PRIMARY KEY (id);


--
-- Name: activity_logs_actor_user_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX activity_logs_actor_user_id_index ON public.activity_logs USING btree (actor_user_id);


--
-- Name: activity_logs_created_at_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX activity_logs_created_at_index ON public.activity_logs USING btree (created_at DESC, id DESC);


--
-- Name: activity_logs_event_created_at_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX activity_logs_event_created_at_index ON public.activity_logs USING btree (event, created_at);


--
-- Name: activity_logs_subject_type_subject_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX activity_logs_subject_type_subject_id_index ON public.activity_logs USING btree (subject_type, subject_id);


--
-- Name: cache_expiration_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX cache_expiration_index ON public.cache USING btree (expiration);


--
-- Name: cache_locks_expiration_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX cache_locks_expiration_index ON public.cache_locks USING btree (expiration);


--
-- Name: campaign_effective_awards_child_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX campaign_effective_awards_child_id_index ON public.campaign_effective_awards USING btree (child_id);


--
-- Name: campaign_registrations_campaign_id_status_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX campaign_registrations_campaign_id_status_index ON public.campaign_registrations USING btree (campaign_id, status);


--
-- Name: campaign_registrations_child_id_status_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX campaign_registrations_child_id_status_index ON public.campaign_registrations USING btree (child_id, status);


--
-- Name: campaign_registrations_created_by_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX campaign_registrations_created_by_index ON public.campaign_registrations USING btree (created_by);


--
-- Name: campaign_registrations_delivery_point_id_status_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX campaign_registrations_delivery_point_id_status_index ON public.campaign_registrations USING btree (delivery_point_id, status);


--
-- Name: campaign_registrations_organization_id_campaign_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX campaign_registrations_organization_id_campaign_id_index ON public.campaign_registrations USING btree (organization_id, campaign_id);


--
-- Name: campaign_registrations_validation_status_campaign_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX campaign_registrations_validation_status_campaign_id_index ON public.campaign_registrations USING btree (validation_status, campaign_id);


--
-- Name: campaigns_created_by_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX campaigns_created_by_index ON public.campaigns USING btree (created_by);


--
-- Name: child_guardians_child_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX child_guardians_child_id_index ON public.child_guardians USING btree (child_id);


--
-- Name: child_guardians_created_by_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX child_guardians_created_by_index ON public.child_guardians USING btree (created_by);


--
-- Name: child_guardians_guardian_id_ended_at_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX child_guardians_guardian_id_ended_at_index ON public.child_guardians USING btree (guardian_id, ended_at);


--
-- Name: child_guardians_one_current_pair_unique; Type: INDEX; Schema: public; Owner: -
--

CREATE UNIQUE INDEX child_guardians_one_current_pair_unique ON public.child_guardians USING btree (child_id, guardian_id) WHERE (ended_at IS NULL);


--
-- Name: child_guardians_one_current_primary_unique; Type: INDEX; Schema: public; Owner: -
--

CREATE UNIQUE INDEX child_guardians_one_current_primary_unique ON public.child_guardians USING btree (child_id) WHERE ((is_primary = true) AND (ended_at IS NULL));


--
-- Name: children_birth_date_status_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX children_birth_date_status_index ON public.children USING btree (birth_date, status);


--
-- Name: children_created_by_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX children_created_by_index ON public.children USING btree (created_by);


--
-- Name: children_document_hmac_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX children_document_hmac_index ON public.children USING btree (rut_hmac) WHERE (rut_hmac IS NOT NULL);


--
-- Name: children_duplicate_review_status_created_at_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX children_duplicate_review_status_created_at_index ON public.children USING btree (duplicate_review_status, created_at);


--
-- Name: children_duplicate_reviewed_by_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX children_duplicate_reviewed_by_index ON public.children USING btree (duplicate_reviewed_by);


--
-- Name: children_last_name_first_name_birth_date_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX children_last_name_first_name_birth_date_index ON public.children USING btree (last_name, first_name, birth_date);


--
-- Name: children_municipal_canonical_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX children_municipal_canonical_id_index ON public.children USING btree (municipal_canonical_id);


--
-- Name: children_possible_duplicate_of_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX children_possible_duplicate_of_index ON public.children USING btree (possible_duplicate_of);


--
-- Name: children_sector_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX children_sector_id_index ON public.children USING btree (sector_id);


--
-- Name: deliveries_campaign_registration_id_status_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX deliveries_campaign_registration_id_status_index ON public.deliveries USING btree (campaign_registration_id, status);


--
-- Name: deliveries_delivered_by_delivered_at_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX deliveries_delivered_by_delivered_at_index ON public.deliveries USING btree (delivered_by, delivered_at);


--
-- Name: deliveries_one_current_per_registration_unique; Type: INDEX; Schema: public; Owner: -
--

CREATE UNIQUE INDEX deliveries_one_current_per_registration_unique ON public.deliveries USING btree (campaign_registration_id) WHERE ((status)::text = 'entregada'::text);


--
-- Name: deliveries_receiver_guardian_id_delivered_at_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX deliveries_receiver_guardian_id_delivered_at_index ON public.deliveries USING btree (receiver_guardian_id, delivered_at);


--
-- Name: deliveries_representative_organization_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX deliveries_representative_organization_id_index ON public.deliveries USING btree (representative_organization_id);


--
-- Name: deliveries_void_approved_by_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX deliveries_void_approved_by_index ON public.deliveries USING btree (void_approved_by);


--
-- Name: deliveries_voided_by_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX deliveries_voided_by_index ON public.deliveries USING btree (voided_by);


--
-- Name: delivery_authorizations_authorizing_guardian_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX delivery_authorizations_authorizing_guardian_id_index ON public.delivery_authorizations USING btree (authorizing_guardian_id);


--
-- Name: delivery_authorizations_campaign_registration_id_revoked_at_con; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX delivery_authorizations_campaign_registration_id_revoked_at_con ON public.delivery_authorizations USING btree (campaign_registration_id, revoked_at, consumed_at);


--
-- Name: delivery_authorizations_documented_by_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX delivery_authorizations_documented_by_index ON public.delivery_authorizations USING btree (documented_by);


--
-- Name: delivery_authorizations_issued_by_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX delivery_authorizations_issued_by_index ON public.delivery_authorizations USING btree (issued_by);


--
-- Name: delivery_evidence_delivery_id_created_at_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX delivery_evidence_delivery_id_created_at_index ON public.delivery_evidence USING btree (delivery_id, created_at);


--
-- Name: delivery_evidence_uploaded_by_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX delivery_evidence_uploaded_by_index ON public.delivery_evidence USING btree (uploaded_by);


--
-- Name: delivery_items_delivery_id_campaign_registration_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX delivery_items_delivery_id_campaign_registration_id_index ON public.delivery_items USING btree (delivery_id, campaign_registration_id);


--
-- Name: delivery_items_toy_assignment_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX delivery_items_toy_assignment_id_index ON public.delivery_items USING btree (toy_assignment_id);


--
-- Name: delivery_points_sector_id_is_active_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX delivery_points_sector_id_is_active_index ON public.delivery_points USING btree (sector_id, is_active);


--
-- Name: delivery_receipts_created_by_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX delivery_receipts_created_by_index ON public.delivery_receipts USING btree (created_by);


--
-- Name: delivery_receipts_delivered_at_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX delivery_receipts_delivered_at_index ON public.delivery_receipts USING btree (delivered_at);


--
-- Name: delivery_schedules_delivery_point_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX delivery_schedules_delivery_point_id_index ON public.delivery_schedules USING btree (delivery_point_id);


--
-- Name: guardians_last_name_first_name_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX guardians_last_name_first_name_index ON public.guardians USING btree (last_name, first_name);


--
-- Name: inventory_balances_central_toy_unique; Type: INDEX; Schema: public; Owner: -
--

CREATE UNIQUE INDEX inventory_balances_central_toy_unique ON public.inventory_balances USING btree (toy_id) WHERE (delivery_point_id IS NULL);


--
-- Name: inventory_balances_delivery_point_id_toy_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX inventory_balances_delivery_point_id_toy_id_index ON public.inventory_balances USING btree (delivery_point_id, toy_id);


--
-- Name: inventory_movements_created_by_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX inventory_movements_created_by_index ON public.inventory_movements USING btree (created_by);


--
-- Name: inventory_movements_delivery_id_movement_type_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX inventory_movements_delivery_id_movement_type_index ON public.inventory_movements USING btree (delivery_id, movement_type);


--
-- Name: inventory_movements_inventory_balance_id_occurred_at_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX inventory_movements_inventory_balance_id_occurred_at_index ON public.inventory_movements USING btree (inventory_balance_id, occurred_at);


--
-- Name: inventory_movements_toy_assignment_id_movement_type_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX inventory_movements_toy_assignment_id_movement_type_index ON public.inventory_movements USING btree (toy_assignment_id, movement_type);


--
-- Name: jobs_queue_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX jobs_queue_index ON public.jobs USING btree (queue);


--
-- Name: model_has_permissions_model_id_model_type_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX model_has_permissions_model_id_model_type_index ON public.model_has_permissions USING btree (model_id, model_type);


--
-- Name: model_has_roles_model_id_model_type_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX model_has_roles_model_id_model_type_index ON public.model_has_roles USING btree (model_id, model_type);


--
-- Name: municipal_registration_decisions_actor_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX municipal_registration_decisions_actor_id_index ON public.municipal_registration_decisions USING btree (actor_id);


--
-- Name: municipal_registration_matches_campaign_registration_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX municipal_registration_matches_campaign_registration_id_index ON public.municipal_registration_matches USING btree (campaign_registration_id);


--
-- Name: municipal_registration_matches_candidate_child_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX municipal_registration_matches_candidate_child_id_index ON public.municipal_registration_matches USING btree (candidate_child_id);


--
-- Name: organization_memberships_current_unique; Type: INDEX; Schema: public; Owner: -
--

CREATE UNIQUE INDEX organization_memberships_current_unique ON public.organization_memberships USING btree (user_id, organization_id) WHERE (revoked_at IS NULL);


--
-- Name: organization_memberships_organization_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX organization_memberships_organization_id_index ON public.organization_memberships USING btree (organization_id);


--
-- Name: organization_memberships_user_id_organization_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX organization_memberships_user_id_organization_id_index ON public.organization_memberships USING btree (user_id, organization_id);


--
-- Name: organizations_identity_unique; Type: INDEX; Schema: public; Owner: -
--

CREATE UNIQUE INDEX organizations_identity_unique ON public.organizations USING btree (sector_id, type, lower((name)::text));


--
-- Name: organizations_sector_id_is_active_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX organizations_sector_id_is_active_index ON public.organizations USING btree (sector_id, is_active);


--
-- Name: purchase_items_toy_id_purchase_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX purchase_items_toy_id_purchase_id_index ON public.purchase_items USING btree (toy_id, purchase_id);


--
-- Name: purchase_receipt_items_purchase_item_id_posted_at_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX purchase_receipt_items_purchase_item_id_posted_at_index ON public.purchase_receipt_items USING btree (purchase_item_id, posted_at);


--
-- Name: purchase_receipt_items_purchase_item_id_purchase_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX purchase_receipt_items_purchase_item_id_purchase_id_index ON public.purchase_receipt_items USING btree (purchase_item_id, purchase_id);


--
-- Name: purchase_receipt_items_purchase_receipt_id_purchase_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX purchase_receipt_items_purchase_receipt_id_purchase_id_index ON public.purchase_receipt_items USING btree (purchase_receipt_id, purchase_id);


--
-- Name: purchase_receipts_delivery_point_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX purchase_receipts_delivery_point_id_index ON public.purchase_receipts USING btree (delivery_point_id);


--
-- Name: purchase_receipts_purchase_id_received_at_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX purchase_receipts_purchase_id_received_at_index ON public.purchase_receipts USING btree (purchase_id, received_at);


--
-- Name: purchase_receipts_received_by_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX purchase_receipts_received_by_index ON public.purchase_receipts USING btree (received_by);


--
-- Name: purchases_campaign_id_status_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX purchases_campaign_id_status_index ON public.purchases USING btree (campaign_id, status);


--
-- Name: purchases_created_by_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX purchases_created_by_index ON public.purchases USING btree (created_by);


--
-- Name: purchases_supplier_id_ordered_on_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX purchases_supplier_id_ordered_on_index ON public.purchases USING btree (supplier_id, ordered_on);


--
-- Name: rejection_one_pending_idx; Type: INDEX; Schema: public; Owner: -
--

CREATE UNIQUE INDEX rejection_one_pending_idx ON public.registration_rejection_requests USING btree (campaign_registration_id) WHERE ((status)::text = 'pendiente'::text);


--
-- Name: rejection_registration_history_idx; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX rejection_registration_history_idx ON public.registration_rejection_requests USING btree (campaign_registration_id, id);


--
-- Name: rejection_requester_history_idx; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX rejection_requester_history_idx ON public.registration_rejection_requests USING btree (requester_id, id);


--
-- Name: rejection_reviewer_idx; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX rejection_reviewer_idx ON public.registration_rejection_requests USING btree (reviewer_id);


--
-- Name: rejection_status_queue_idx; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX rejection_status_queue_idx ON public.registration_rejection_requests USING btree (status, id);


--
-- Name: sessions_last_activity_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX sessions_last_activity_index ON public.sessions USING btree (last_activity);


--
-- Name: sessions_user_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX sessions_user_id_index ON public.sessions USING btree (user_id);


--
-- Name: suppliers_legal_name_is_active_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX suppliers_legal_name_is_active_index ON public.suppliers USING btree (legal_name, is_active);


--
-- Name: toy_assignments_assigned_by_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX toy_assignments_assigned_by_index ON public.toy_assignments USING btree (assigned_by);


--
-- Name: toy_assignments_campaign_registration_id_status_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX toy_assignments_campaign_registration_id_status_index ON public.toy_assignments USING btree (campaign_registration_id, status);


--
-- Name: toy_assignments_cancelled_by_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX toy_assignments_cancelled_by_index ON public.toy_assignments USING btree (cancelled_by);


--
-- Name: toy_assignments_delivery_point_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX toy_assignments_delivery_point_id_index ON public.toy_assignments USING btree (delivery_point_id);


--
-- Name: toy_assignments_inventory_balance_id_status_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX toy_assignments_inventory_balance_id_status_index ON public.toy_assignments USING btree (inventory_balance_id, status);


--
-- Name: toy_assignments_one_active_toy_unique; Type: INDEX; Schema: public; Owner: -
--

CREATE UNIQUE INDEX toy_assignments_one_active_toy_unique ON public.toy_assignments USING btree (campaign_registration_id, inventory_balance_id) WHERE ((status)::text = ANY ((ARRAY['reservado'::character varying, 'entregado'::character varying])::text[]));


--
-- Name: toy_categories_parent_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX toy_categories_parent_id_index ON public.toy_categories USING btree (parent_id);


--
-- Name: toy_categories_root_name_unique; Type: INDEX; Schema: public; Owner: -
--

CREATE UNIQUE INDEX toy_categories_root_name_unique ON public.toy_categories USING btree (name) WHERE (parent_id IS NULL);


--
-- Name: toys_recommended_age_min_recommended_age_max_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX toys_recommended_age_min_recommended_age_max_index ON public.toys USING btree (recommended_age_min, recommended_age_max);


--
-- Name: toys_toy_category_id_is_active_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX toys_toy_category_id_is_active_index ON public.toys USING btree (toy_category_id, is_active);


--
-- Name: user_activation_approvals_user_id_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX user_activation_approvals_user_id_id_index ON public.user_activation_approvals USING btree (user_id, id);


--
-- Name: users_delivery_point_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX users_delivery_point_id_index ON public.users USING btree (delivery_point_id);


--
-- Name: users_is_active_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX users_is_active_index ON public.users USING btree (is_active);


--
-- Name: activity_logs activity_logs_immutable; Type: TRIGGER; Schema: public; Owner: -
--

CREATE TRIGGER activity_logs_immutable BEFORE DELETE OR UPDATE ON public.activity_logs FOR EACH ROW EXECUTE FUNCTION public.protect_activity_logs();


--
-- Name: activity_logs activity_logs_no_truncate; Type: TRIGGER; Schema: public; Owner: -
--

CREATE TRIGGER activity_logs_no_truncate BEFORE TRUNCATE ON public.activity_logs FOR EACH STATEMENT EXECUTE FUNCTION public.protect_activity_logs();


--
-- Name: deliveries campaign_effective_award_sync; Type: TRIGGER; Schema: public; Owner: -
--

CREATE TRIGGER campaign_effective_award_sync AFTER INSERT OR UPDATE OF status, campaign_registration_id ON public.deliveries FOR EACH ROW EXECUTE FUNCTION public.synchronize_campaign_effective_award();


--
-- Name: registration_rejection_requests preserve_registration_rejection_history; Type: TRIGGER; Schema: public; Owner: -
--

CREATE TRIGGER preserve_registration_rejection_history BEFORE DELETE OR UPDATE ON public.registration_rejection_requests FOR EACH ROW EXECUTE FUNCTION public.preserve_registration_rejection_history();


--
-- Name: user_activation_approvals 1; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.user_activation_approvals
    ADD CONSTRAINT "1" FOREIGN KEY (approved_by) REFERENCES public.users(id) ON DELETE RESTRICT;


--
-- Name: activity_logs activity_logs_actor_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.activity_logs
    ADD CONSTRAINT activity_logs_actor_user_id_foreign FOREIGN KEY (actor_user_id) REFERENCES public.users(id) ON DELETE SET NULL;


--
-- Name: campaign_code_counters campaign_code_counters_campaign_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.campaign_code_counters
    ADD CONSTRAINT campaign_code_counters_campaign_id_foreign FOREIGN KEY (campaign_id) REFERENCES public.campaigns(id) ON DELETE CASCADE;


--
-- Name: campaign_effective_awards campaign_effective_awards_campaign_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.campaign_effective_awards
    ADD CONSTRAINT campaign_effective_awards_campaign_id_foreign FOREIGN KEY (campaign_id) REFERENCES public.campaigns(id) ON DELETE RESTRICT;


--
-- Name: campaign_effective_awards campaign_effective_awards_child_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.campaign_effective_awards
    ADD CONSTRAINT campaign_effective_awards_child_id_foreign FOREIGN KEY (child_id) REFERENCES public.children(id) ON DELETE RESTRICT;


--
-- Name: campaign_effective_awards campaign_effective_awards_delivery_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.campaign_effective_awards
    ADD CONSTRAINT campaign_effective_awards_delivery_id_foreign FOREIGN KEY (delivery_id) REFERENCES public.deliveries(id) ON DELETE CASCADE;


--
-- Name: campaign_registrations campaign_registrations_campaign_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.campaign_registrations
    ADD CONSTRAINT campaign_registrations_campaign_id_foreign FOREIGN KEY (campaign_id) REFERENCES public.campaigns(id) ON DELETE RESTRICT;


--
-- Name: campaign_registrations campaign_registrations_child_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.campaign_registrations
    ADD CONSTRAINT campaign_registrations_child_id_foreign FOREIGN KEY (child_id) REFERENCES public.children(id) ON DELETE RESTRICT;


--
-- Name: campaign_registrations campaign_registrations_created_by_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.campaign_registrations
    ADD CONSTRAINT campaign_registrations_created_by_foreign FOREIGN KEY (created_by) REFERENCES public.users(id) ON DELETE RESTRICT;


--
-- Name: campaign_registrations campaign_registrations_delivery_point_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.campaign_registrations
    ADD CONSTRAINT campaign_registrations_delivery_point_id_foreign FOREIGN KEY (delivery_point_id) REFERENCES public.delivery_points(id) ON DELETE RESTRICT;


--
-- Name: campaign_registrations campaign_registrations_organization_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.campaign_registrations
    ADD CONSTRAINT campaign_registrations_organization_id_foreign FOREIGN KEY (organization_id) REFERENCES public.organizations(id) ON DELETE RESTRICT;


--
-- Name: campaigns campaigns_created_by_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.campaigns
    ADD CONSTRAINT campaigns_created_by_foreign FOREIGN KEY (created_by) REFERENCES public.users(id) ON DELETE RESTRICT;


--
-- Name: child_guardians child_guardians_child_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.child_guardians
    ADD CONSTRAINT child_guardians_child_id_foreign FOREIGN KEY (child_id) REFERENCES public.children(id) ON DELETE RESTRICT;


--
-- Name: child_guardians child_guardians_created_by_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.child_guardians
    ADD CONSTRAINT child_guardians_created_by_foreign FOREIGN KEY (created_by) REFERENCES public.users(id) ON DELETE RESTRICT;


--
-- Name: child_guardians child_guardians_guardian_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.child_guardians
    ADD CONSTRAINT child_guardians_guardian_id_foreign FOREIGN KEY (guardian_id) REFERENCES public.guardians(id) ON DELETE RESTRICT;


--
-- Name: children children_created_by_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.children
    ADD CONSTRAINT children_created_by_foreign FOREIGN KEY (created_by) REFERENCES public.users(id) ON DELETE RESTRICT;


--
-- Name: children children_duplicate_reviewed_by_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.children
    ADD CONSTRAINT children_duplicate_reviewed_by_foreign FOREIGN KEY (duplicate_reviewed_by) REFERENCES public.users(id) ON DELETE RESTRICT;


--
-- Name: children children_municipal_canonical_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.children
    ADD CONSTRAINT children_municipal_canonical_id_foreign FOREIGN KEY (municipal_canonical_id) REFERENCES public.children(id) ON DELETE RESTRICT;


--
-- Name: children children_possible_duplicate_of_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.children
    ADD CONSTRAINT children_possible_duplicate_of_foreign FOREIGN KEY (possible_duplicate_of) REFERENCES public.children(id) ON DELETE RESTRICT;


--
-- Name: children children_sector_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.children
    ADD CONSTRAINT children_sector_id_foreign FOREIGN KEY (sector_id) REFERENCES public.sectors(id) ON DELETE RESTRICT;


--
-- Name: deliveries deliveries_authorization_registration_fk; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.deliveries
    ADD CONSTRAINT deliveries_authorization_registration_fk FOREIGN KEY (delivery_authorization_id, campaign_registration_id) REFERENCES public.delivery_authorizations(id, campaign_registration_id) ON DELETE RESTRICT;


--
-- Name: deliveries deliveries_campaign_registration_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.deliveries
    ADD CONSTRAINT deliveries_campaign_registration_id_foreign FOREIGN KEY (campaign_registration_id) REFERENCES public.campaign_registrations(id) ON DELETE RESTRICT;


--
-- Name: deliveries deliveries_delivered_by_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.deliveries
    ADD CONSTRAINT deliveries_delivered_by_foreign FOREIGN KEY (delivered_by) REFERENCES public.users(id) ON DELETE RESTRICT;


--
-- Name: deliveries deliveries_delivery_authorization_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.deliveries
    ADD CONSTRAINT deliveries_delivery_authorization_id_foreign FOREIGN KEY (delivery_authorization_id) REFERENCES public.delivery_authorizations(id) ON DELETE RESTRICT;


--
-- Name: deliveries deliveries_guardian_link_fk; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.deliveries
    ADD CONSTRAINT deliveries_guardian_link_fk FOREIGN KEY (receiver_guardian_link_id, child_id, receiver_guardian_id) REFERENCES public.child_guardians(id, child_id, guardian_id) ON DELETE RESTRICT;


--
-- Name: deliveries deliveries_receiver_guardian_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.deliveries
    ADD CONSTRAINT deliveries_receiver_guardian_id_foreign FOREIGN KEY (receiver_guardian_id) REFERENCES public.guardians(id) ON DELETE RESTRICT;


--
-- Name: deliveries deliveries_registration_child_fk; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.deliveries
    ADD CONSTRAINT deliveries_registration_child_fk FOREIGN KEY (campaign_registration_id, child_id) REFERENCES public.campaign_registrations(id, child_id) ON DELETE RESTRICT;


--
-- Name: deliveries deliveries_representative_organization_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.deliveries
    ADD CONSTRAINT deliveries_representative_organization_id_foreign FOREIGN KEY (representative_organization_id) REFERENCES public.organizations(id) ON DELETE RESTRICT;


--
-- Name: deliveries deliveries_void_approved_by_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.deliveries
    ADD CONSTRAINT deliveries_void_approved_by_foreign FOREIGN KEY (void_approved_by) REFERENCES public.users(id) ON DELETE RESTRICT;


--
-- Name: deliveries deliveries_voided_by_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.deliveries
    ADD CONSTRAINT deliveries_voided_by_foreign FOREIGN KEY (voided_by) REFERENCES public.users(id) ON DELETE RESTRICT;


--
-- Name: delivery_authorizations delivery_authorizations_authorizing_guardian_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.delivery_authorizations
    ADD CONSTRAINT delivery_authorizations_authorizing_guardian_id_foreign FOREIGN KEY (authorizing_guardian_id) REFERENCES public.guardians(id) ON DELETE RESTRICT;


--
-- Name: delivery_authorizations delivery_authorizations_campaign_registration_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.delivery_authorizations
    ADD CONSTRAINT delivery_authorizations_campaign_registration_id_foreign FOREIGN KEY (campaign_registration_id) REFERENCES public.campaign_registrations(id) ON DELETE RESTRICT;


--
-- Name: delivery_authorizations delivery_authorizations_documented_by_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.delivery_authorizations
    ADD CONSTRAINT delivery_authorizations_documented_by_foreign FOREIGN KEY (documented_by) REFERENCES public.users(id) ON DELETE RESTRICT;


--
-- Name: delivery_authorizations delivery_authorizations_issued_by_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.delivery_authorizations
    ADD CONSTRAINT delivery_authorizations_issued_by_foreign FOREIGN KEY (issued_by) REFERENCES public.users(id) ON DELETE RESTRICT;


--
-- Name: delivery_evidence delivery_evidence_delivery_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.delivery_evidence
    ADD CONSTRAINT delivery_evidence_delivery_id_foreign FOREIGN KEY (delivery_id) REFERENCES public.deliveries(id) ON DELETE RESTRICT;


--
-- Name: delivery_evidence delivery_evidence_uploaded_by_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.delivery_evidence
    ADD CONSTRAINT delivery_evidence_uploaded_by_foreign FOREIGN KEY (uploaded_by) REFERENCES public.users(id) ON DELETE RESTRICT;


--
-- Name: delivery_items delivery_items_assignment_registration_fk; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.delivery_items
    ADD CONSTRAINT delivery_items_assignment_registration_fk FOREIGN KEY (toy_assignment_id, campaign_registration_id) REFERENCES public.toy_assignments(id, campaign_registration_id) ON DELETE RESTRICT;


--
-- Name: delivery_items delivery_items_delivery_registration_fk; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.delivery_items
    ADD CONSTRAINT delivery_items_delivery_registration_fk FOREIGN KEY (delivery_id, campaign_registration_id) REFERENCES public.deliveries(id, campaign_registration_id) ON DELETE RESTRICT;


--
-- Name: delivery_points delivery_points_sector_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.delivery_points
    ADD CONSTRAINT delivery_points_sector_id_foreign FOREIGN KEY (sector_id) REFERENCES public.sectors(id) ON DELETE RESTRICT;


--
-- Name: delivery_receipts delivery_receipts_created_by_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.delivery_receipts
    ADD CONSTRAINT delivery_receipts_created_by_foreign FOREIGN KEY (created_by) REFERENCES public.users(id) ON DELETE RESTRICT;


--
-- Name: delivery_receipts delivery_receipts_delivery_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.delivery_receipts
    ADD CONSTRAINT delivery_receipts_delivery_id_foreign FOREIGN KEY (delivery_id) REFERENCES public.deliveries(id) ON DELETE RESTRICT;


--
-- Name: delivery_schedules delivery_schedules_campaign_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.delivery_schedules
    ADD CONSTRAINT delivery_schedules_campaign_id_foreign FOREIGN KEY (campaign_id) REFERENCES public.campaigns(id) ON DELETE RESTRICT;


--
-- Name: delivery_schedules delivery_schedules_delivery_point_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.delivery_schedules
    ADD CONSTRAINT delivery_schedules_delivery_point_id_foreign FOREIGN KEY (delivery_point_id) REFERENCES public.delivery_points(id) ON DELETE RESTRICT;


--
-- Name: institutional_admin_authorizations institutional_admin_authorizations_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.institutional_admin_authorizations
    ADD CONSTRAINT institutional_admin_authorizations_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE RESTRICT;


--
-- Name: inventory_balances inventory_balances_delivery_point_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.inventory_balances
    ADD CONSTRAINT inventory_balances_delivery_point_id_foreign FOREIGN KEY (delivery_point_id) REFERENCES public.delivery_points(id) ON DELETE RESTRICT;


--
-- Name: inventory_balances inventory_balances_toy_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.inventory_balances
    ADD CONSTRAINT inventory_balances_toy_id_foreign FOREIGN KEY (toy_id) REFERENCES public.toys(id) ON DELETE RESTRICT;


--
-- Name: inventory_movements inventory_movements_created_by_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.inventory_movements
    ADD CONSTRAINT inventory_movements_created_by_foreign FOREIGN KEY (created_by) REFERENCES public.users(id) ON DELETE RESTRICT;


--
-- Name: inventory_movements inventory_movements_delivery_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.inventory_movements
    ADD CONSTRAINT inventory_movements_delivery_id_foreign FOREIGN KEY (delivery_id) REFERENCES public.deliveries(id) ON DELETE RESTRICT;


--
-- Name: inventory_movements inventory_movements_inventory_balance_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.inventory_movements
    ADD CONSTRAINT inventory_movements_inventory_balance_id_foreign FOREIGN KEY (inventory_balance_id) REFERENCES public.inventory_balances(id) ON DELETE RESTRICT;


--
-- Name: inventory_movements inventory_movements_purchase_receipt_item_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.inventory_movements
    ADD CONSTRAINT inventory_movements_purchase_receipt_item_id_foreign FOREIGN KEY (purchase_receipt_item_id) REFERENCES public.purchase_receipt_items(id) ON DELETE RESTRICT;


--
-- Name: inventory_movements inventory_movements_reversal_of_movement_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.inventory_movements
    ADD CONSTRAINT inventory_movements_reversal_of_movement_id_foreign FOREIGN KEY (reversal_of_movement_id) REFERENCES public.inventory_movements(id) ON DELETE RESTRICT;


--
-- Name: inventory_movements inventory_movements_reversal_source_fk; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.inventory_movements
    ADD CONSTRAINT inventory_movements_reversal_source_fk FOREIGN KEY (reversal_of_movement_id, inventory_balance_id, toy_assignment_id, delivery_id) REFERENCES public.inventory_movements(id, inventory_balance_id, toy_assignment_id, delivery_id) ON DELETE RESTRICT;


--
-- Name: inventory_movements inventory_movements_toy_assignment_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.inventory_movements
    ADD CONSTRAINT inventory_movements_toy_assignment_id_foreign FOREIGN KEY (toy_assignment_id) REFERENCES public.toy_assignments(id) ON DELETE RESTRICT;


--
-- Name: model_has_permissions model_has_permissions_permission_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.model_has_permissions
    ADD CONSTRAINT model_has_permissions_permission_id_foreign FOREIGN KEY (permission_id) REFERENCES public.permissions(id) ON DELETE CASCADE;


--
-- Name: model_has_roles model_has_roles_role_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.model_has_roles
    ADD CONSTRAINT model_has_roles_role_id_foreign FOREIGN KEY (role_id) REFERENCES public.roles(id) ON DELETE CASCADE;


--
-- Name: municipal_registration_decisions municipal_registration_decisions_actor_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.municipal_registration_decisions
    ADD CONSTRAINT municipal_registration_decisions_actor_id_foreign FOREIGN KEY (actor_id) REFERENCES public.users(id) ON DELETE RESTRICT;


--
-- Name: municipal_registration_decisions municipal_registration_decisions_campaign_registration_id_forei; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.municipal_registration_decisions
    ADD CONSTRAINT municipal_registration_decisions_campaign_registration_id_forei FOREIGN KEY (campaign_registration_id) REFERENCES public.campaign_registrations(id) ON DELETE RESTRICT;


--
-- Name: municipal_registration_decisions municipal_registration_decisions_municipal_registration_match_i; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.municipal_registration_decisions
    ADD CONSTRAINT municipal_registration_decisions_municipal_registration_match_i FOREIGN KEY (municipal_registration_match_id) REFERENCES public.municipal_registration_matches(id) ON DELETE RESTRICT;


--
-- Name: municipal_registration_matches municipal_registration_matches_campaign_registration_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.municipal_registration_matches
    ADD CONSTRAINT municipal_registration_matches_campaign_registration_id_foreign FOREIGN KEY (campaign_registration_id) REFERENCES public.campaign_registrations(id) ON DELETE RESTRICT;


--
-- Name: municipal_registration_matches municipal_registration_matches_candidate_child_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.municipal_registration_matches
    ADD CONSTRAINT municipal_registration_matches_candidate_child_id_foreign FOREIGN KEY (candidate_child_id) REFERENCES public.children(id) ON DELETE RESTRICT;


--
-- Name: organization_memberships organization_memberships_granted_by_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.organization_memberships
    ADD CONSTRAINT organization_memberships_granted_by_foreign FOREIGN KEY (granted_by) REFERENCES public.users(id) ON DELETE RESTRICT;


--
-- Name: organization_memberships organization_memberships_organization_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.organization_memberships
    ADD CONSTRAINT organization_memberships_organization_id_foreign FOREIGN KEY (organization_id) REFERENCES public.organizations(id) ON DELETE RESTRICT;


--
-- Name: organization_memberships organization_memberships_revoked_by_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.organization_memberships
    ADD CONSTRAINT organization_memberships_revoked_by_foreign FOREIGN KEY (revoked_by) REFERENCES public.users(id) ON DELETE RESTRICT;


--
-- Name: organization_memberships organization_memberships_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.organization_memberships
    ADD CONSTRAINT organization_memberships_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE RESTRICT;


--
-- Name: organizations organizations_sector_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.organizations
    ADD CONSTRAINT organizations_sector_id_foreign FOREIGN KEY (sector_id) REFERENCES public.sectors(id) ON DELETE RESTRICT;


--
-- Name: purchase_items purchase_items_purchase_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.purchase_items
    ADD CONSTRAINT purchase_items_purchase_id_foreign FOREIGN KEY (purchase_id) REFERENCES public.purchases(id) ON DELETE RESTRICT;


--
-- Name: purchase_items purchase_items_toy_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.purchase_items
    ADD CONSTRAINT purchase_items_toy_id_foreign FOREIGN KEY (toy_id) REFERENCES public.toys(id) ON DELETE RESTRICT;


--
-- Name: purchase_receipt_items purchase_receipt_items_item_purchase_fk; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.purchase_receipt_items
    ADD CONSTRAINT purchase_receipt_items_item_purchase_fk FOREIGN KEY (purchase_item_id, purchase_id) REFERENCES public.purchase_items(id, purchase_id) ON DELETE RESTRICT;


--
-- Name: purchase_receipt_items purchase_receipt_items_receipt_purchase_fk; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.purchase_receipt_items
    ADD CONSTRAINT purchase_receipt_items_receipt_purchase_fk FOREIGN KEY (purchase_receipt_id, purchase_id) REFERENCES public.purchase_receipts(id, purchase_id) ON DELETE RESTRICT;


--
-- Name: purchase_receipts purchase_receipts_delivery_point_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.purchase_receipts
    ADD CONSTRAINT purchase_receipts_delivery_point_id_foreign FOREIGN KEY (delivery_point_id) REFERENCES public.delivery_points(id) ON DELETE RESTRICT;


--
-- Name: purchase_receipts purchase_receipts_purchase_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.purchase_receipts
    ADD CONSTRAINT purchase_receipts_purchase_id_foreign FOREIGN KEY (purchase_id) REFERENCES public.purchases(id) ON DELETE RESTRICT;


--
-- Name: purchase_receipts purchase_receipts_received_by_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.purchase_receipts
    ADD CONSTRAINT purchase_receipts_received_by_foreign FOREIGN KEY (received_by) REFERENCES public.users(id) ON DELETE RESTRICT;


--
-- Name: purchases purchases_campaign_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.purchases
    ADD CONSTRAINT purchases_campaign_id_foreign FOREIGN KEY (campaign_id) REFERENCES public.campaigns(id) ON DELETE RESTRICT;


--
-- Name: purchases purchases_created_by_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.purchases
    ADD CONSTRAINT purchases_created_by_foreign FOREIGN KEY (created_by) REFERENCES public.users(id) ON DELETE RESTRICT;


--
-- Name: purchases purchases_supplier_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.purchases
    ADD CONSTRAINT purchases_supplier_id_foreign FOREIGN KEY (supplier_id) REFERENCES public.suppliers(id) ON DELETE RESTRICT;


--
-- Name: registration_rejection_requests registration_rejection_requests_campaign_registration_id_foreig; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.registration_rejection_requests
    ADD CONSTRAINT registration_rejection_requests_campaign_registration_id_foreig FOREIGN KEY (campaign_registration_id) REFERENCES public.campaign_registrations(id) ON DELETE RESTRICT;


--
-- Name: registration_rejection_requests registration_rejection_requests_requester_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.registration_rejection_requests
    ADD CONSTRAINT registration_rejection_requests_requester_id_foreign FOREIGN KEY (requester_id) REFERENCES public.users(id) ON DELETE RESTRICT;


--
-- Name: registration_rejection_requests registration_rejection_requests_reviewer_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.registration_rejection_requests
    ADD CONSTRAINT registration_rejection_requests_reviewer_id_foreign FOREIGN KEY (reviewer_id) REFERENCES public.users(id) ON DELETE RESTRICT;


--
-- Name: role_has_permissions role_has_permissions_permission_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.role_has_permissions
    ADD CONSTRAINT role_has_permissions_permission_id_foreign FOREIGN KEY (permission_id) REFERENCES public.permissions(id) ON DELETE CASCADE;


--
-- Name: role_has_permissions role_has_permissions_role_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.role_has_permissions
    ADD CONSTRAINT role_has_permissions_role_id_foreign FOREIGN KEY (role_id) REFERENCES public.roles(id) ON DELETE CASCADE;


--
-- Name: toy_assignments toy_assignments_assigned_by_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.toy_assignments
    ADD CONSTRAINT toy_assignments_assigned_by_foreign FOREIGN KEY (assigned_by) REFERENCES public.users(id) ON DELETE RESTRICT;


--
-- Name: toy_assignments toy_assignments_balance_point_fk; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.toy_assignments
    ADD CONSTRAINT toy_assignments_balance_point_fk FOREIGN KEY (inventory_balance_id, delivery_point_id) REFERENCES public.inventory_balances(id, delivery_point_id) ON DELETE RESTRICT;


--
-- Name: toy_assignments toy_assignments_cancelled_by_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.toy_assignments
    ADD CONSTRAINT toy_assignments_cancelled_by_foreign FOREIGN KEY (cancelled_by) REFERENCES public.users(id) ON DELETE RESTRICT;


--
-- Name: toy_assignments toy_assignments_registration_point_fk; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.toy_assignments
    ADD CONSTRAINT toy_assignments_registration_point_fk FOREIGN KEY (campaign_registration_id, delivery_point_id) REFERENCES public.campaign_registrations(id, delivery_point_id) ON DELETE RESTRICT;


--
-- Name: toy_categories toy_categories_parent_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.toy_categories
    ADD CONSTRAINT toy_categories_parent_id_foreign FOREIGN KEY (parent_id) REFERENCES public.toy_categories(id) ON DELETE RESTRICT;


--
-- Name: toys toys_toy_category_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.toys
    ADD CONSTRAINT toys_toy_category_id_foreign FOREIGN KEY (toy_category_id) REFERENCES public.toy_categories(id) ON DELETE RESTRICT;


--
-- Name: user_activation_approvals user_activation_approvals_institutional_authorization_id_foreig; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.user_activation_approvals
    ADD CONSTRAINT user_activation_approvals_institutional_authorization_id_foreig FOREIGN KEY (institutional_authorization_id) REFERENCES public.institutional_admin_authorizations(id) ON DELETE RESTRICT;


--
-- Name: user_activation_approvals user_activation_approvals_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.user_activation_approvals
    ADD CONSTRAINT user_activation_approvals_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE RESTRICT;


--
-- Name: users users_delivery_point_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.users
    ADD CONSTRAINT users_delivery_point_id_foreign FOREIGN KEY (delivery_point_id) REFERENCES public.delivery_points(id) ON DELETE RESTRICT;


--
-- PostgreSQL database dump complete
--

\unrestrict b3tqo08AiO3M8mO9g6ACEtfpCouSwahvkCDPFzIyYDzFDfRJnB7Y300G6dk5Snx


-- ============================================================================
-- 2. DML BASE: MIGRACIONES APLICADAS, ROLES Y PERMISOS
-- ============================================================================
--
-- PostgreSQL database dump
--

\restrict 7LAnwVNnugeGdvBS25OxjmYSxvaLPV6alQLDUOBubfzn6yGDTOMbWfyT7dy3wiM

-- Dumped from database version 17.12
-- Dumped by pg_dump version 17.12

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
-- Data for Name: migrations; Type: TABLE DATA; Schema: public; Owner: -
--

INSERT INTO public.migrations (id, migration, batch) VALUES (1, '0001_01_01_000000_create_users_table', 1);
INSERT INTO public.migrations (id, migration, batch) VALUES (2, '0001_01_01_000001_create_cache_table', 1);
INSERT INTO public.migrations (id, migration, batch) VALUES (3, '0001_01_01_000002_create_jobs_table', 1);
INSERT INTO public.migrations (id, migration, batch) VALUES (4, '2026_11_19_000001_add_is_active_to_users_table', 1);
INSERT INTO public.migrations (id, migration, batch) VALUES (5, '2026_11_19_000002_create_activity_logs_table', 1);
INSERT INTO public.migrations (id, migration, batch) VALUES (6, '2026_11_19_044007_create_permission_tables', 1);
INSERT INTO public.migrations (id, migration, batch) VALUES (7, '2026_11_19_050001_create_campaigns_table', 1);
INSERT INTO public.migrations (id, migration, batch) VALUES (8, '2026_11_19_050002_create_sectors_and_delivery_points_tables', 1);
INSERT INTO public.migrations (id, migration, batch) VALUES (9, '2026_11_19_050003_create_guardians_and_children_tables', 1);
INSERT INTO public.migrations (id, migration, batch) VALUES (10, '2026_11_19_050004_create_child_guardians_table', 1);
INSERT INTO public.migrations (id, migration, batch) VALUES (11, '2026_11_19_050005_create_campaign_registrations_tables', 1);
INSERT INTO public.migrations (id, migration, batch) VALUES (12, '2026_11_19_050006_create_toy_categories_and_toys_tables', 1);
INSERT INTO public.migrations (id, migration, batch) VALUES (13, '2026_11_19_050007_create_inventory_balances_table', 1);
INSERT INTO public.migrations (id, migration, batch) VALUES (14, '2026_11_19_050008_create_suppliers_and_purchases_tables', 1);
INSERT INTO public.migrations (id, migration, batch) VALUES (15, '2026_11_19_050009_create_purchase_items_table', 1);
INSERT INTO public.migrations (id, migration, batch) VALUES (16, '2026_11_19_050010_create_purchase_receipts_tables', 1);
INSERT INTO public.migrations (id, migration, batch) VALUES (17, '2026_11_19_050011_create_toy_assignments_table', 1);
INSERT INTO public.migrations (id, migration, batch) VALUES (18, '2026_11_19_050012_create_delivery_authorizations_table', 1);
INSERT INTO public.migrations (id, migration, batch) VALUES (19, '2026_11_19_050013_create_deliveries_tables', 1);
INSERT INTO public.migrations (id, migration, batch) VALUES (20, '2026_11_19_050014_create_inventory_movements_table', 1);
INSERT INTO public.migrations (id, migration, batch) VALUES (21, '2026_11_19_050015_create_delivery_receipts_and_evidence_tables', 1);
INSERT INTO public.migrations (id, migration, batch) VALUES (22, '2026_11_19_050016_add_business_integrity_constraints', 1);
INSERT INTO public.migrations (id, migration, batch) VALUES (23, '2026_11_20_000001_add_c1_campaign_and_child_details', 1);
INSERT INTO public.migrations (id, migration, batch) VALUES (24, '2026_11_22_000001_add_inventory_catalog_fields', 1);
INSERT INTO public.migrations (id, migration, batch) VALUES (25, '2026_11_22_000002_support_exact_gross_purchase_prices', 1);
INSERT INTO public.migrations (id, migration, batch) VALUES (26, '2026_11_22_000003_allow_unsigned_delivery_receipts', 1);
INSERT INTO public.migrations (id, migration, batch) VALUES (27, '2026_11_23_000001_create_user_activation_approvals_table', 1);
INSERT INTO public.migrations (id, migration, batch) VALUES (28, '2026_11_24_000001_add_institutional_administration', 1);
INSERT INTO public.migrations (id, migration, batch) VALUES (29, '2026_11_26_000001_create_registration_rejection_requests', 1);
INSERT INTO public.migrations (id, migration, batch) VALUES (30, '2026_11_29_000001_allow_central_inventory_and_uncategorized_toys', 1);
INSERT INTO public.migrations (id, migration, batch) VALUES (31, '2026_11_29_000002_assign_deliverers_to_delivery_points', 1);
INSERT INTO public.migrations (id, migration, batch) VALUES (32, '2026_11_29_000003_support_user_retirement_and_optional_activation_reference', 1);
INSERT INTO public.migrations (id, migration, batch) VALUES (33, '2026_11_29_000004_create_delivery_schedules', 1);
INSERT INTO public.migrations (id, migration, batch) VALUES (34, '2026_12_01_000001_create_participating_organizations', 1);
INSERT INTO public.migrations (id, migration, batch) VALUES (35, '2026_12_01_000002_add_municipal_registration_review', 1);
INSERT INTO public.migrations (id, migration, batch) VALUES (36, '2026_12_08_000001_add_must_change_password_to_users_table', 1);
INSERT INTO public.migrations (id, migration, batch) VALUES (37, '2026_12_08_000002_add_child_documents_and_duplicate_justification', 1);
INSERT INTO public.migrations (id, migration, batch) VALUES (38, '2026_12_08_000003_add_subsidiary_pickup_and_id_scan_to_deliveries', 1);
INSERT INTO public.migrations (id, migration, batch) VALUES (39, '2026_12_08_000004_make_activity_logs_immutable', 1);
INSERT INTO public.migrations (id, migration, batch) VALUES (40, '2026_12_08_000005_add_rbac_scope_permissions', 1);
INSERT INTO public.migrations (id, migration, batch) VALUES (41, '2026_12_08_000006_allow_guardians_without_run', 1);
INSERT INTO public.migrations (id, migration, batch) VALUES (42, '2026_12_08_000007_separate_delivery_void_and_harden_audit_logs', 1);


--
-- Data for Name: permissions; Type: TABLE DATA; Schema: public; Owner: -
--

INSERT INTO public.permissions (id, name, guard_name, created_at, updated_at) VALUES (1, 'campaign_registrations.rejection.request', 'web', '2026-12-08 11:49:57', '2026-12-08 11:49:57');
INSERT INTO public.permissions (id, name, guard_name, created_at, updated_at) VALUES (2, 'campaign_registrations.rejection.review', 'web', '2026-12-08 11:49:57', '2026-12-08 11:49:57');
INSERT INTO public.permissions (id, name, guard_name, created_at, updated_at) VALUES (3, 'reports.municipal', 'web', '2026-12-08 11:49:57', '2026-12-08 11:49:57');
INSERT INTO public.permissions (id, name, guard_name, created_at, updated_at) VALUES (4, 'toys.catalog.manage', 'web', '2026-12-08 11:49:57', '2026-12-08 11:49:57');
INSERT INTO public.permissions (id, name, guard_name, created_at, updated_at) VALUES (5, 'organizations.manage', 'web', '2026-12-08 11:49:57', '2026-12-08 11:49:57');
INSERT INTO public.permissions (id, name, guard_name, created_at, updated_at) VALUES (6, 'campaign_registrations.review', 'web', '2026-12-08 11:49:57', '2026-12-08 11:49:57');
INSERT INTO public.permissions (id, name, guard_name, created_at, updated_at) VALUES (7, 'scope.organization', 'web', '2026-12-08 11:49:57', '2026-12-08 11:49:57');
INSERT INTO public.permissions (id, name, guard_name, created_at, updated_at) VALUES (8, 'scope.delivery_point', 'web', '2026-12-08 11:49:57', '2026-12-08 11:49:57');
INSERT INTO public.permissions (id, name, guard_name, created_at, updated_at) VALUES (9, 'deliveries.void', 'web', '2026-12-08 11:49:57', '2026-12-08 11:49:57');
INSERT INTO public.permissions (id, name, guard_name, created_at, updated_at) VALUES (10, 'users.view', 'web', '2026-12-08 11:49:58', '2026-12-08 11:49:58');
INSERT INTO public.permissions (id, name, guard_name, created_at, updated_at) VALUES (11, 'users.create', 'web', '2026-12-08 11:49:58', '2026-12-08 11:49:58');
INSERT INTO public.permissions (id, name, guard_name, created_at, updated_at) VALUES (12, 'users.update', 'web', '2026-12-08 11:49:58', '2026-12-08 11:49:58');
INSERT INTO public.permissions (id, name, guard_name, created_at, updated_at) VALUES (13, 'users.deactivate', 'web', '2026-12-08 11:49:58', '2026-12-08 11:49:58');
INSERT INTO public.permissions (id, name, guard_name, created_at, updated_at) VALUES (14, 'users.assign_roles', 'web', '2026-12-08 11:49:58', '2026-12-08 11:49:58');
INSERT INTO public.permissions (id, name, guard_name, created_at, updated_at) VALUES (15, 'permissions.manage', 'web', '2026-12-08 11:49:58', '2026-12-08 11:49:58');
INSERT INTO public.permissions (id, name, guard_name, created_at, updated_at) VALUES (16, 'children.view', 'web', '2026-12-08 11:49:58', '2026-12-08 11:49:58');
INSERT INTO public.permissions (id, name, guard_name, created_at, updated_at) VALUES (17, 'children.directory.view', 'web', '2026-12-08 11:49:58', '2026-12-08 11:49:58');
INSERT INTO public.permissions (id, name, guard_name, created_at, updated_at) VALUES (18, 'children.create', 'web', '2026-12-08 11:49:58', '2026-12-08 11:49:58');
INSERT INTO public.permissions (id, name, guard_name, created_at, updated_at) VALUES (19, 'children.update', 'web', '2026-12-08 11:49:58', '2026-12-08 11:49:58');
INSERT INTO public.permissions (id, name, guard_name, created_at, updated_at) VALUES (20, 'campaigns.view', 'web', '2026-12-08 11:49:58', '2026-12-08 11:49:58');
INSERT INTO public.permissions (id, name, guard_name, created_at, updated_at) VALUES (21, 'campaigns.manage', 'web', '2026-12-08 11:49:58', '2026-12-08 11:49:58');
INSERT INTO public.permissions (id, name, guard_name, created_at, updated_at) VALUES (22, 'sectors.view', 'web', '2026-12-08 11:49:58', '2026-12-08 11:49:58');
INSERT INTO public.permissions (id, name, guard_name, created_at, updated_at) VALUES (23, 'sectors.manage', 'web', '2026-12-08 11:49:58', '2026-12-08 11:49:58');
INSERT INTO public.permissions (id, name, guard_name, created_at, updated_at) VALUES (24, 'delivery_points.view', 'web', '2026-12-08 11:49:58', '2026-12-08 11:49:58');
INSERT INTO public.permissions (id, name, guard_name, created_at, updated_at) VALUES (25, 'delivery_points.manage', 'web', '2026-12-08 11:49:58', '2026-12-08 11:49:58');
INSERT INTO public.permissions (id, name, guard_name, created_at, updated_at) VALUES (26, 'campaign_registrations.view', 'web', '2026-12-08 11:49:58', '2026-12-08 11:49:58');
INSERT INTO public.permissions (id, name, guard_name, created_at, updated_at) VALUES (27, 'campaign_registrations.create', 'web', '2026-12-08 11:49:58', '2026-12-08 11:49:58');
INSERT INTO public.permissions (id, name, guard_name, created_at, updated_at) VALUES (28, 'inventory.manage', 'web', '2026-12-08 11:49:58', '2026-12-08 11:49:58');
INSERT INTO public.permissions (id, name, guard_name, created_at, updated_at) VALUES (29, 'purchases.manage', 'web', '2026-12-08 11:49:58', '2026-12-08 11:49:58');
INSERT INTO public.permissions (id, name, guard_name, created_at, updated_at) VALUES (30, 'deliveries.register', 'web', '2026-12-08 11:49:58', '2026-12-08 11:49:58');
INSERT INTO public.permissions (id, name, guard_name, created_at, updated_at) VALUES (31, 'deliveries.receipts.view', 'web', '2026-12-08 11:49:58', '2026-12-08 11:49:58');
INSERT INTO public.permissions (id, name, guard_name, created_at, updated_at) VALUES (32, 'deliveries.evidence.download', 'web', '2026-12-08 11:49:58', '2026-12-08 11:49:58');
INSERT INTO public.permissions (id, name, guard_name, created_at, updated_at) VALUES (33, 'deliveries.evidence.upload', 'web', '2026-12-08 11:49:58', '2026-12-08 11:49:58');
INSERT INTO public.permissions (id, name, guard_name, created_at, updated_at) VALUES (34, 'deliveries.receipts.view_own', 'web', '2026-12-08 11:49:58', '2026-12-08 11:49:58');
INSERT INTO public.permissions (id, name, guard_name, created_at, updated_at) VALUES (35, 'deliveries.evidence.download_own', 'web', '2026-12-08 11:49:58', '2026-12-08 11:49:58');
INSERT INTO public.permissions (id, name, guard_name, created_at, updated_at) VALUES (36, 'deliveries.evidence.upload_own', 'web', '2026-12-08 11:49:58', '2026-12-08 11:49:58');
INSERT INTO public.permissions (id, name, guard_name, created_at, updated_at) VALUES (37, 'reports.view', 'web', '2026-12-08 11:49:58', '2026-12-08 11:49:58');
INSERT INTO public.permissions (id, name, guard_name, created_at, updated_at) VALUES (38, 'audit.view', 'web', '2026-12-08 11:49:58', '2026-12-08 11:49:58');


--
-- Data for Name: roles; Type: TABLE DATA; Schema: public; Owner: -
--

INSERT INTO public.roles (id, name, guard_name, created_at, updated_at) VALUES (1, 'Administrador', 'web', '2026-12-08 11:49:58', '2026-12-08 11:49:58');
INSERT INTO public.roles (id, name, guard_name, created_at, updated_at) VALUES (2, 'Coordinador', 'web', '2026-12-08 11:49:58', '2026-12-08 11:49:58');
INSERT INTO public.roles (id, name, guard_name, created_at, updated_at) VALUES (3, 'Encargado', 'web', '2026-12-08 11:49:58', '2026-12-08 11:49:58');
INSERT INTO public.roles (id, name, guard_name, created_at, updated_at) VALUES (4, 'Entregador', 'web', '2026-12-08 11:49:58', '2026-12-08 11:49:58');
INSERT INTO public.roles (id, name, guard_name, created_at, updated_at) VALUES (5, 'Supervisor', 'web', '2026-12-08 11:49:58', '2026-12-08 11:49:58');


--
-- Data for Name: role_has_permissions; Type: TABLE DATA; Schema: public; Owner: -
--

INSERT INTO public.role_has_permissions (permission_id, role_id) VALUES (1, 1);
INSERT INTO public.role_has_permissions (permission_id, role_id) VALUES (2, 1);
INSERT INTO public.role_has_permissions (permission_id, role_id) VALUES (10, 1);
INSERT INTO public.role_has_permissions (permission_id, role_id) VALUES (11, 1);
INSERT INTO public.role_has_permissions (permission_id, role_id) VALUES (12, 1);
INSERT INTO public.role_has_permissions (permission_id, role_id) VALUES (13, 1);
INSERT INTO public.role_has_permissions (permission_id, role_id) VALUES (14, 1);
INSERT INTO public.role_has_permissions (permission_id, role_id) VALUES (15, 1);
INSERT INTO public.role_has_permissions (permission_id, role_id) VALUES (16, 1);
INSERT INTO public.role_has_permissions (permission_id, role_id) VALUES (17, 1);
INSERT INTO public.role_has_permissions (permission_id, role_id) VALUES (18, 1);
INSERT INTO public.role_has_permissions (permission_id, role_id) VALUES (19, 1);
INSERT INTO public.role_has_permissions (permission_id, role_id) VALUES (20, 1);
INSERT INTO public.role_has_permissions (permission_id, role_id) VALUES (21, 1);
INSERT INTO public.role_has_permissions (permission_id, role_id) VALUES (22, 1);
INSERT INTO public.role_has_permissions (permission_id, role_id) VALUES (23, 1);
INSERT INTO public.role_has_permissions (permission_id, role_id) VALUES (24, 1);
INSERT INTO public.role_has_permissions (permission_id, role_id) VALUES (25, 1);
INSERT INTO public.role_has_permissions (permission_id, role_id) VALUES (26, 1);
INSERT INTO public.role_has_permissions (permission_id, role_id) VALUES (27, 1);
INSERT INTO public.role_has_permissions (permission_id, role_id) VALUES (28, 1);
INSERT INTO public.role_has_permissions (permission_id, role_id) VALUES (29, 1);
INSERT INTO public.role_has_permissions (permission_id, role_id) VALUES (30, 1);
INSERT INTO public.role_has_permissions (permission_id, role_id) VALUES (31, 1);
INSERT INTO public.role_has_permissions (permission_id, role_id) VALUES (32, 1);
INSERT INTO public.role_has_permissions (permission_id, role_id) VALUES (33, 1);
INSERT INTO public.role_has_permissions (permission_id, role_id) VALUES (34, 1);
INSERT INTO public.role_has_permissions (permission_id, role_id) VALUES (35, 1);
INSERT INTO public.role_has_permissions (permission_id, role_id) VALUES (36, 1);
INSERT INTO public.role_has_permissions (permission_id, role_id) VALUES (37, 1);
INSERT INTO public.role_has_permissions (permission_id, role_id) VALUES (38, 1);
INSERT INTO public.role_has_permissions (permission_id, role_id) VALUES (9, 1);
INSERT INTO public.role_has_permissions (permission_id, role_id) VALUES (3, 1);
INSERT INTO public.role_has_permissions (permission_id, role_id) VALUES (4, 1);
INSERT INTO public.role_has_permissions (permission_id, role_id) VALUES (5, 1);
INSERT INTO public.role_has_permissions (permission_id, role_id) VALUES (6, 1);
INSERT INTO public.role_has_permissions (permission_id, role_id) VALUES (10, 2);
INSERT INTO public.role_has_permissions (permission_id, role_id) VALUES (16, 2);
INSERT INTO public.role_has_permissions (permission_id, role_id) VALUES (17, 2);
INSERT INTO public.role_has_permissions (permission_id, role_id) VALUES (18, 2);
INSERT INTO public.role_has_permissions (permission_id, role_id) VALUES (19, 2);
INSERT INTO public.role_has_permissions (permission_id, role_id) VALUES (20, 2);
INSERT INTO public.role_has_permissions (permission_id, role_id) VALUES (21, 2);
INSERT INTO public.role_has_permissions (permission_id, role_id) VALUES (22, 2);
INSERT INTO public.role_has_permissions (permission_id, role_id) VALUES (23, 2);
INSERT INTO public.role_has_permissions (permission_id, role_id) VALUES (24, 2);
INSERT INTO public.role_has_permissions (permission_id, role_id) VALUES (25, 2);
INSERT INTO public.role_has_permissions (permission_id, role_id) VALUES (26, 2);
INSERT INTO public.role_has_permissions (permission_id, role_id) VALUES (27, 2);
INSERT INTO public.role_has_permissions (permission_id, role_id) VALUES (28, 2);
INSERT INTO public.role_has_permissions (permission_id, role_id) VALUES (29, 2);
INSERT INTO public.role_has_permissions (permission_id, role_id) VALUES (30, 2);
INSERT INTO public.role_has_permissions (permission_id, role_id) VALUES (31, 2);
INSERT INTO public.role_has_permissions (permission_id, role_id) VALUES (32, 2);
INSERT INTO public.role_has_permissions (permission_id, role_id) VALUES (37, 2);
INSERT INTO public.role_has_permissions (permission_id, role_id) VALUES (38, 2);
INSERT INTO public.role_has_permissions (permission_id, role_id) VALUES (9, 2);
INSERT INTO public.role_has_permissions (permission_id, role_id) VALUES (16, 3);
INSERT INTO public.role_has_permissions (permission_id, role_id) VALUES (17, 3);
INSERT INTO public.role_has_permissions (permission_id, role_id) VALUES (18, 3);
INSERT INTO public.role_has_permissions (permission_id, role_id) VALUES (19, 3);
INSERT INTO public.role_has_permissions (permission_id, role_id) VALUES (20, 3);
INSERT INTO public.role_has_permissions (permission_id, role_id) VALUES (22, 3);
INSERT INTO public.role_has_permissions (permission_id, role_id) VALUES (24, 3);
INSERT INTO public.role_has_permissions (permission_id, role_id) VALUES (26, 3);
INSERT INTO public.role_has_permissions (permission_id, role_id) VALUES (27, 3);
INSERT INTO public.role_has_permissions (permission_id, role_id) VALUES (28, 3);
INSERT INTO public.role_has_permissions (permission_id, role_id) VALUES (30, 3);
INSERT INTO public.role_has_permissions (permission_id, role_id) VALUES (33, 3);
INSERT INTO public.role_has_permissions (permission_id, role_id) VALUES (7, 3);
INSERT INTO public.role_has_permissions (permission_id, role_id) VALUES (16, 4);
INSERT INTO public.role_has_permissions (permission_id, role_id) VALUES (30, 4);
INSERT INTO public.role_has_permissions (permission_id, role_id) VALUES (34, 4);
INSERT INTO public.role_has_permissions (permission_id, role_id) VALUES (35, 4);
INSERT INTO public.role_has_permissions (permission_id, role_id) VALUES (36, 4);
INSERT INTO public.role_has_permissions (permission_id, role_id) VALUES (8, 4);
INSERT INTO public.role_has_permissions (permission_id, role_id) VALUES (10, 5);
INSERT INTO public.role_has_permissions (permission_id, role_id) VALUES (11, 5);
INSERT INTO public.role_has_permissions (permission_id, role_id) VALUES (12, 5);
INSERT INTO public.role_has_permissions (permission_id, role_id) VALUES (16, 5);
INSERT INTO public.role_has_permissions (permission_id, role_id) VALUES (17, 5);
INSERT INTO public.role_has_permissions (permission_id, role_id) VALUES (18, 5);
INSERT INTO public.role_has_permissions (permission_id, role_id) VALUES (19, 5);
INSERT INTO public.role_has_permissions (permission_id, role_id) VALUES (20, 5);
INSERT INTO public.role_has_permissions (permission_id, role_id) VALUES (22, 5);
INSERT INTO public.role_has_permissions (permission_id, role_id) VALUES (24, 5);
INSERT INTO public.role_has_permissions (permission_id, role_id) VALUES (26, 5);
INSERT INTO public.role_has_permissions (permission_id, role_id) VALUES (27, 5);
INSERT INTO public.role_has_permissions (permission_id, role_id) VALUES (28, 5);
INSERT INTO public.role_has_permissions (permission_id, role_id) VALUES (30, 5);
INSERT INTO public.role_has_permissions (permission_id, role_id) VALUES (33, 5);
INSERT INTO public.role_has_permissions (permission_id, role_id) VALUES (34, 5);
INSERT INTO public.role_has_permissions (permission_id, role_id) VALUES (35, 5);
INSERT INTO public.role_has_permissions (permission_id, role_id) VALUES (36, 5);
INSERT INTO public.role_has_permissions (permission_id, role_id) VALUES (37, 5);
INSERT INTO public.role_has_permissions (permission_id, role_id) VALUES (38, 5);
INSERT INTO public.role_has_permissions (permission_id, role_id) VALUES (5, 5);


--
-- Name: migrations_id_seq; Type: SEQUENCE SET; Schema: public; Owner: -
--

SELECT pg_catalog.setval('public.migrations_id_seq', 42, true);


--
-- Name: permissions_id_seq; Type: SEQUENCE SET; Schema: public; Owner: -
--

SELECT pg_catalog.setval('public.permissions_id_seq', 38, true);


--
-- Name: roles_id_seq; Type: SEQUENCE SET; Schema: public; Owner: -
--

SELECT pg_catalog.setval('public.roles_id_seq', 5, true);


--
-- PostgreSQL database dump complete
--

\unrestrict 7LAnwVNnugeGdvBS25OxjmYSxvaLPV6alQLDUOBubfzn6yGDTOMbWfyT7dy3wiM


-- ============================================================================
-- DATOS INICIALES DE PRUEBA (DML)
-- Todos los datos son ficticios. Los niños se registran sin RUT y no se
-- incluyen apoderados, porque el RUT del apoderado se guarda cifrado con la
-- clave de cada instalación y no puede escribirse directamente en SQL.
-- ============================================================================

-- Territorios
INSERT INTO public.sectors (code, name, created_at, updated_at) VALUES
    ('CENTRO', 'Sector Centro', now(), now()),
    ('NORTE', 'Sector Norte', now(), now()),
    ('SUR', 'Sector Sur', now(), now());

-- Organizaciones participantes, cada una dentro de su sector
INSERT INTO public.organizations (sector_id, name, type, created_at, updated_at)
SELECT s.id, v.name, v.type, now(), now()
FROM (VALUES
    ('CENTRO', 'Junta de Vecinos Centro', 'junta_vecinos'),
    ('NORTE', 'Jardín Infantil Los Aromos', 'jardin_infantil'),
    ('SUR', 'Club Deportivo Sur', 'otra')
) AS v(sector_code, name, type)
JOIN public.sectors s ON s.code = v.sector_code;

-- Puntos de entrega
INSERT INTO public.delivery_points (sector_id, code, name, address, created_at, updated_at)
SELECT s.id, v.code, v.name, v.address, now(), now()
FROM (VALUES
    ('CENTRO', 'P-CENTRO', 'Sede vecinal Centro', 'Avenida Principal 100'),
    ('NORTE', 'P-NORTE', 'Gimnasio municipal Norte', 'Calle Los Aromos 250'),
    ('SUR', 'P-SUR', 'Escuela Básica Sur', 'Pasaje Las Rosas 45')
) AS v(sector_code, code, name, address)
JOIN public.sectors s ON s.code = v.sector_code;

-- Campaña abierta
INSERT INTO public.campaigns (name, year, starts_on, ends_on, status, description, created_at, updated_at)
VALUES ('Navidad Solidaria 2026', 2026, DATE '2026-12-01', DATE '2026-12-24', 'open',
        'Campaña municipal de entrega de juguetes para niños y niñas de 1 a 10 años.', now(), now());

-- Fecha y horario de entrega de cada punto para la campaña
INSERT INTO public.delivery_schedules (campaign_id, delivery_point_id, delivery_date, starts_at, ends_at, created_at, updated_at)
SELECT c.id, p.id, v.delivery_date, v.starts_at, v.ends_at, now(), now()
FROM (VALUES
    ('P-CENTRO', DATE '2026-12-20', TIME '10:00', TIME '14:00'),
    ('P-NORTE', DATE '2026-12-21', TIME '10:00', TIME '13:00'),
    ('P-SUR', DATE '2026-12-22', TIME '15:00', TIME '19:00')
) AS v(point_code, delivery_date, starts_at, ends_at)
JOIN public.delivery_points p ON p.code = v.point_code
JOIN public.campaigns c ON c.name = 'Navidad Solidaria 2026';

-- Catálogo de juguetes
INSERT INTO public.toy_categories (name, description, created_at, updated_at) VALUES
    ('Construcción', 'Bloques y juegos de armar', now(), now()),
    ('Muñecas y figuras', 'Muñecas, peluches y figuras', now(), now()),
    ('Deportes', 'Pelotas y juegos al aire libre', now(), now()),
    ('Juegos de mesa', 'Rompecabezas y juegos de mesa', now(), now());

INSERT INTO public.toys (toy_category_id, sku, name, recommended_age_min, recommended_age_max, recommended_sex, unit_cost, created_at, updated_at)
SELECT k.id, v.sku, v.name, v.age_min, v.age_max, 'unisex', v.unit_cost, now(), now()
FROM (VALUES
    ('Construcción', 'BLOQ-01', 'Set de bloques', 3, 8, 8990.00),
    ('Muñecas y figuras', 'MUN-01', 'Muñeca de trapo', 1, 6, 6990.00),
    ('Deportes', 'PEL-01', 'Pelota de fútbol', 5, 10, 4990.00),
    ('Juegos de mesa', 'ROMP-01', 'Rompecabezas de 48 piezas', 4, 9, 3990.00)
) AS v(category, sku, name, age_min, age_max, unit_cost)
JOIN public.toy_categories k ON k.name = v.category;

-- Existencias: bodega central (sin punto) y unidades distribuidas a cada punto
INSERT INTO public.inventory_balances (toy_id, delivery_point_id, on_hand_quantity, reserved_quantity, minimum_quantity, created_at, updated_at)
SELECT t.id, p.id, v.on_hand, 0, v.minimum, now(), now()
FROM (VALUES
    ('BLOQ-01', NULL, 20, 5), ('BLOQ-01', 'P-CENTRO', 10, 2), ('BLOQ-01', 'P-NORTE', 8, 2),
    ('MUN-01', NULL, 15, 5), ('MUN-01', 'P-CENTRO', 6, 1), ('MUN-01', 'P-SUR', 6, 1),
    ('PEL-01', NULL, 25, 5), ('PEL-01', 'P-NORTE', 10, 2), ('PEL-01', 'P-SUR', 10, 2),
    ('ROMP-01', NULL, 12, 3), ('ROMP-01', 'P-CENTRO', 5, 1)
) AS v(sku, point_code, on_hand, minimum)
JOIN public.toys t ON t.sku = v.sku
LEFT JOIN public.delivery_points p ON p.code = v.point_code;

-- Beneficiarios ficticios (sin RUT)
INSERT INTO public.children (first_name, last_name, second_last_name, birth_date, sex, sector_id, created_at, updated_at)
SELECT v.first_name, v.last_name, v.second_last_name, v.birth_date, v.sex, s.id, now(), now()
FROM (VALUES
    ('Tomás', 'Prueba', 'Uno', DATE '2019-05-10', 'M', 'CENTRO'),
    ('Valentina', 'Prueba', 'Dos', DATE '2021-08-22', 'F', 'CENTRO'),
    ('Benjamín', 'Prueba', 'Tres', DATE '2017-02-03', 'M', 'NORTE'),
    ('Isidora', 'Prueba', 'Cuatro', DATE '2022-11-15', 'F', 'NORTE'),
    ('Agustín', 'Prueba', 'Cinco', DATE '2018-07-30', 'M', 'SUR'),
    ('Florencia', 'Prueba', 'Seis', DATE '2020-03-09', 'F', 'SUR')
) AS v(first_name, last_name, second_last_name, birth_date, sex, sector_code)
JOIN public.sectors s ON s.code = v.sector_code;

-- Inscripciones en la campaña, una por beneficiario, en el punto y la organización de su sector
INSERT INTO public.campaign_registrations
    (campaign_id, child_id, delivery_point_id, organization_id, sequence_number, code, age_reference_on, validation_status, created_at, updated_at)
SELECT c.id, b.id, p.id, o.id, v.seq, 'NAV-2026-' || lpad(v.seq::text, 6, '0'), c.starts_on, v.validation, now(), now()
FROM (VALUES
    (1, 'Tomás', 'Uno', 'P-CENTRO', 'Junta de Vecinos Centro', 'validated'),
    (2, 'Valentina', 'Dos', 'P-CENTRO', 'Junta de Vecinos Centro', 'pending'),
    (3, 'Benjamín', 'Tres', 'P-NORTE', 'Jardín Infantil Los Aromos', 'validated'),
    (4, 'Isidora', 'Cuatro', 'P-NORTE', 'Jardín Infantil Los Aromos', 'pending'),
    (5, 'Agustín', 'Cinco', 'P-SUR', 'Club Deportivo Sur', 'validated'),
    (6, 'Florencia', 'Seis', 'P-SUR', 'Club Deportivo Sur', 'observed')
) AS v(seq, first_name, second_last_name, point_code, organization, validation)
JOIN public.campaigns c ON c.name = 'Navidad Solidaria 2026'
JOIN public.children b ON b.first_name = v.first_name AND b.second_last_name = v.second_last_name
JOIN public.delivery_points p ON p.code = v.point_code
JOIN public.organizations o ON o.name = v.organization;

-- El contador de códigos continúa desde la última inscripción cargada
INSERT INTO public.campaign_code_counters (campaign_id, last_number, created_at, updated_at)
SELECT c.id, 6, now(), now() FROM public.campaigns c WHERE c.name = 'Navidad Solidaria 2026';
