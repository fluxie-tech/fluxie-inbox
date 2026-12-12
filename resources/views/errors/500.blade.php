@extends('errors.layout')

{{-- O botão é um link para a mesma URL: a CSP bloqueia script inline. --}}
@section('code', '500')
@section('title', 'Algo deu errado do nosso lado')
@section('message', 'O erro foi registrado. Tente de novo em instantes.')
@section('action_label', 'Tentar de novo')
@section('action_href', request()->fullUrl())
