{{-- Proyecto: acs-exam-web | Organización: A-Code Solutions | Vista: errors/405.blade.php (MPW-V3 §6.6.2, §7.3, §8.1, §8.2) --}}
@extends('layouts.error')

@section('code', '405')
@section('title', 'Operación no disponible')
@section('message', 'Esta dirección no se puede abrir directamente desde el navegador. Regresa a la página anterior y usa las opciones del sistema.')
@section('accentBar', 'bg-acode-warning')
@section('iconBox', 'bg-acode-warning/15 border border-acode-warning/40 text-acode-primary')
@section('icon', 'warning')
