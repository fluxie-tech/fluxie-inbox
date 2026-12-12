@extends('errors.layout')

@section('code', '403')
@section('title', 'Você não tem acesso a esta tela')
@section('message', 'Peça a quem administra o sistema.')
@section('action_label', 'Voltar para a Fila')
@section('action_href', route('inbox'))
