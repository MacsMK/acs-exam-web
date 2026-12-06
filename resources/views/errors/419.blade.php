{{-- Proyecto: acs-exam-web | Organización: A-Code Solutions | Vista: errors/419.blade.php (MPW-V3 §6.6.2, §7.3, §8.1, §8.2) --}}
@extends('layouts.error')

@section('code', '419')
@section('title', 'La página expiró')
@section('message', 'Por seguridad, el formulario dejó de ser válido porque tu sesión expiró o la página estuvo abierta demasiado tiempo. Regresa, recarga la página e inténtalo de nuevo; si el problema continúa, inicia sesión nuevamente.')
@section('accentBar', 'bg-acode-tech')
@section('iconBox', 'bg-acode-tech/10 border border-acode-tech/25 text-acode-tech')
@section('icon', 'clock')
