/**
 * Avisa o servidor de que este utilizador tem a página aberta, para o painel de
 * admin saber quantos cadastrados estão online. Ver App\Services\PresencaOnline.
 *
 * Só é incluído para quem tem sessão iniciada — os visitantes sem conta não são
 * contados, por isso nem sequer avisam.
 *
 * Só avisa enquanto o separador está à vista: alguém que deixou o site aberto
 * noutro separador há uma hora não está "online" em nenhum sentido útil, e
 * deixa de contar passada a janela.
 */
(function () {
    var script = document.currentScript;

    if (!script || !script.dataset.url || !window.fetch) {
        return;
    }

    var url = script.dataset.url;
    var intervalo = Math.max(15, parseInt(script.dataset.intervalo, 10) || 60) * 1000;
    var temporizador = null;

    function avisar() {
        fetch(url, {
            method: 'POST',
            credentials: 'same-origin',
            keepalive: true,
            headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' },
        }).catch(function () {
            // Sem rede, ou o servidor ocupado: não há nada a fazer nem a mostrar.
        });
    }

    function comecar() {
        if (temporizador === null) {
            avisar();
            temporizador = setInterval(avisar, intervalo);
        }
    }

    function parar() {
        clearInterval(temporizador);
        temporizador = null;
    }

    document.addEventListener('visibilitychange', function () {
        document.hidden ? parar() : comecar();
    });

    if (!document.hidden) {
        comecar();
    }
})();
