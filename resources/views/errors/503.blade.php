@extends('errors.layout')

{{-- Sem consulta ao banco na restauração: ele está sendo trocado. A CSP bloqueia script inline, então a recarga é por meta. --}}
@section('head')
    <meta http-equiv="refresh" content="10">
@endsection
@section('code', '503')
@if (app(\App\Services\Backup\Restore\RestoreProgress::class)->isRunning())
    @section('sem_banco', '1')
    @section('title', 'Restauração do banco em andamento')
    @section('message', 'O sistema volta em instantes. Esta página recarrega sozinha.')
@else
    @section('title', 'Estamos em manutenção')
    @section('message', 'Voltamos em alguns minutos. Esta página se atualiza sozinha.')
@endif
