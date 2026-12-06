{{-- Proyecto: acs-exam-web | Organización: A-Code Solutions | Vista: errors/400.blade.php (MPW-V3 §6.6.2, §7.3, §8.1, §8.2) --}}
@extends('layouts.error')

@section('code', '400')
@section('title', 'Solicitud no válida')
@section('message', 'La solicitud no corresponde a una operación permitida, por ejemplo porque los datos enviados no son del tipo esperado. Regresa a la página anterior y vuelve a intentarlo desde las opciones del sistema.')
@section('accentBar', 'bg-acode-warning')
@section('iconBox', 'bg-acode-warning/15 border border-acode-warning/40 text-acode-primary')
@section('icon', 'warning')
