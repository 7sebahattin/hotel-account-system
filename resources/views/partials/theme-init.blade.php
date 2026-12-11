{{--
    Tema ilk boyamadan ÖNCE çözülür (açık → koyu "çakma" yanıp sönmeyi önler).
    Kayıtlı seçim varsa o, yoksa işletim sistemi tercihi kullanılır; hiçbir şey
    sunucuya gitmez (tercih yalnızca bu tarayıcıda, localStorage 'lemon-theme').
    Düğme ve sistem değişikliğini izleme: resources/js/theme.js.
    Bu script <link>/@vite'tan ÖNCE yer almalıdır.
--}}
<script>
    (function () {
        var theme = null;
        try { theme = localStorage.getItem('lemon-theme'); } catch (e) {}
        if (theme !== 'light' && theme !== 'dark') {
            theme = window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light';
        }
        document.documentElement.setAttribute('data-theme', theme);
    })();
</script>
