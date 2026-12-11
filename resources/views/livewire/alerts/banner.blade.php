{{-- Sem faixa: só o estado para o sino, o toast e o som (alerts.js), que vive aqui porque o Banner está em todo layout e o sino é lazy,
     e a região de alerta, sempre na página e vazia. Nenhum dos dois ocupa altura. --}}
<div>
    <i hidden data-alert-state="{{ json_encode($alertState) }}"></i>
    <div role="alert" aria-live="assertive" class="sr-only"></div>
</div>
