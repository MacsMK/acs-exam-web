{{-- Proyecto: acs-exam-web | Organización: A-Code Solutions | Vista: errors/409.blade.php (MPW-V3 §6.6.2, §7.3, §8.1, §8.2) --}}
@extends('layouts.error')

@section('code', '409')
@section('title', 'La acción ya no está vigente')
@section('message', 'La información cambió mientras se enviaba tu solicitud, por ejemplo por un envío repetido o una acción realizada en otra pestaña. Regresa a la página anterior y recárgala para continuar con los datos actualizados.')
@section('accentBar', 'bg-acode-warning')
@section('iconBox', 'bg-acode-warning/15 border border-acode-warning/40 text-acode-primary')
@section('icon', 'warning')
