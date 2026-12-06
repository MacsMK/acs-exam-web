{{-- Proyecto: acs-exam-web | Organización: A-Code Solutions | Vista: errors/429.blade.php (MPW-V3 §6.6.2, §7.3, §8.1, §8.2) --}}
@extends('layouts.error')

@section('code', '429')
@section('title', 'Demasiados intentos')
@section('message', 'Realizaste demasiadas solicitudes en poco tiempo. Por seguridad, espera un minuto e inténtalo de nuevo.')
@section('accentBar', 'bg-acode-warning')
@section('iconBox', 'bg-acode-warning/15 border border-acode-warning/40 text-acode-primary')
@section('icon', 'lock')
