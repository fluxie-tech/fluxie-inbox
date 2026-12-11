@extends('errors.layout')

@section('code', '419')
@section('title', 'Sua sessão expirou')
@section('message', 'Por segurança, entre de novo. Se você escrevia uma mensagem, o rascunho ficou guardado neste navegador.')
@section('action_label', 'Entrar de novo')
@section('action_href', route('login'))
