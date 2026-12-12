@extends('errors.layout')

@section('code', '404')
@section('title', 'Não encontramos esta página')
@section('message', 'O endereço pode ter mudado.')
@section('action_label', 'Voltar para a Fila')
@section('action_href', route('inbox'))
