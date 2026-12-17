/**
 * Avisa o servidor de que esta página está aberta, para o painel de admin saber
 * quantas pessoas estão online. Ver App\Services\PresencaOnline.
 *
 * Só avisa enquanto o separador está à vista: alguém que deixou o site aberto
 * noutro separador há uma hora não está "online" em nenhum sentido útil, e
 * deixa de contar passada a janela.
 *
 * Os robôs não executam JavaScript, por isso não chegam aqui — é por isso que a
 * contagem são pessoas e não pedidos.
 */
(function () {
    var script = document.currentScript;

    if (!script || !script.dataset.url || !window.fetch) {
        return;
    }

    var url = script.dataset.url;
    var intervalo = Math.max(15, parseInt(script.dataset.intervalo, 10) || 60) * 1000;
    var temporizador = null;

    /**
     * Um identificador deste browser, que sobrevive ao login: o Laravel muda o
     * id da sessão quando alguém inicia sessão, e sem isto o visitante de há
     * um instante e o utilizador de agora contavam como duas pessoas.
     */
    function identificador() {
        try {
            var guardado = localStorage.getItem('presenca_id');

            if (guardado && /^[a-f0-9]{16,64}$/.test(guardado)) {
                return guardado;
            }

            var bytes = new Uint8Array(16);
            crypto.getRandomValues(bytes);
            var novo = Array.prototype.map.call(bytes, function (b) {
                return ('0' + b.toString(16)).slice(-2);
            }).join('');

            localStorage.setItem('presenca_id', novo);

            return novo;
        } catch (e) {
            // Armazenamento bloqueado (navegação privada, por exemplo): o
            // servidor cai no id da sessão, que só falha no instante do login.
            return '';
        }
    }

    function avisar() {
        var corpo = new URLSearchParams();
        corpo.set('v', identificador());

        fetch(url, {
            method: 'POST',
            body: corpo,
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
