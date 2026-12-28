#!/bin/bash
# Sete processos de fila no mesmo container, um por tipo de trabalho, para um lento não segurar os outros:
#   outbound  envio ao cliente. UM só: as mensagens de cada conversa saem na ordem, e o envio humanizado espera segundos.
#   inbound   ingestão do webhook do WAHA e download de mídia (um download demorado não atrasa o envio nem a tela).
#   realtime  avisos de tela (Reverb) e, por rede de segurança, a fila `default`, onde cai o que não escolheu fila.
#   google    contatos para o Google: o People API pede escrita sequencial e pode demorar ou limitar (429).
#   history   recuperação de mensagens após queda e importação inicial: trabalhos longos, longe da fila ao vivo.
#   media     download da mídia das mensagens recuperadas/importadas: não atrasa a recuperação nem o recebimento ao vivo.
#   bot       conversa do bot: o bloco Esperar dorme dentro do job. UM só: as execuções de cada ticket saem em ordem.
# Se um processo morrer, os outros são encerrados e o container sai, para o Coolify reiniciar todos juntos.
artisan=/var/www/html/artisan
pids=()

# O vigia da atualização só a dá por concluída quando o worker também está na versão nova.
# Insiste até gravar (o banco pode estar subindo junto), fora das filas; `disown` a tira do `wait` lá embaixo.
(until timeout 20 php "$artisan" app:report-version worker; do sleep 5; done) &
disown

start() {
    php "$artisan" queue:work "$@" --timeout="${TIMEOUT:-120}" --max-time=3600 &
    pids+=($!)
}

# --sleep=0: a conexão `redis` já espera o job no BLPOP (`block_for`); sem ele o worker ainda dormiria 3 s depois de cada espera vazia.
# A `redis_history` não bloqueia, então fica com o sleep padrão (senão giraria sem pausa).
start --queue=outbound --tries=1 --sleep=0
start --queue=inbound --tries=3 --sleep=0
start --queue=realtime,default --tries=3 --sleep=0
start --queue=google --tries=1 --sleep=0
TIMEOUT=900 start redis_history --queue=history --tries=1
start --queue=media --tries=3 --sleep=0
start --queue=bot --tries=6 --sleep=0

trap 'kill -TERM "${pids[@]}" 2>/dev/null' TERM INT

wait -n
status=$?

kill -TERM "${pids[@]}" 2>/dev/null
wait
exit "$status"
