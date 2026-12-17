{{--
    O que o painel faz quando o Livewire recebe "419 página expirada".

    Por omissão o Livewire mostra um confirm() em inglês — "This page has
    expired. Would you like to refresh the page?" — e mostra-o uma vez por cada
    widget que se actualiza sozinho, por isso saíam vários seguidos. Acontece
    sempre que a sessão termina noutro separador (sair do site, por exemplo)
    enquanto o painel está aberto.

    Aqui recarrega-se a página, que leva ao login se a sessão acabou mesmo, ou
    traz um token novo se foi só o token que ficou para trás.

    A salvaguarda: se o 419 for persistente (cookies bloqueados, por exemplo),
    cada recarga voltava a falhar e a página ficava num ciclo. Recarrega-se no
    máximo uma vez em cada 30 segundos.
--}}
<script>
    (function () {
        function registar() {
            window.Livewire.onPageExpired(function () {
                var chave = 'painel-sessao-expirada-em';
                var agora = Date.now();

                try {
                    if (agora - (parseInt(sessionStorage.getItem(chave), 10) || 0) < 30000) {
                        return;
                    }

                    sessionStorage.setItem(chave, String(agora));
                } catch (e) {
                    // sem sessionStorage: arrisca-se uma recarga
                }

                window.location.reload();
            });
        }

        if (window.Livewire) {
            registar();
        } else {
            document.addEventListener('livewire:load', registar);
        }
    })();
</script>
