<dialog id="ask-dialog" aria-labelledby="ask-title">
    <div class="data-heading"><h2 id="ask-title">@include('partials.icon',['name'=>'spark']) Ask PesoLens</h2><button aria-label="Close answers" type="button" data-close-ask>@include('partials.icon',['name'=>'close'])</button></div>
    <p>Ask in English or Filipino about budgets, prices, wages, bank fees, exchange rates, crypto or money news. Current-rate answers use the latest stored BSP bulletin and show its exact check time.</p>
    <form id="ask-form"><input aria-label="Question" placeholder="How much goes to education?" maxlength="180" minlength="2" required autocomplete="off"><button aria-label="Find answer" type="submit">@include('partials.icon',['name'=>'arrow'])</button></form>
    <div class="samples">@foreach(['Economic overview','Health vs education','USD to PHP','NCR minimum wage','GCash fees','Bitcoin price'] as $question)<button type="button">{{ $question }}</button>@endforeach</div>
    <div id="answer" role="status" aria-live="polite"></div>
    <small>Groq only summarizes non-numeric explanations. Exact rates come directly from the matched public records. Check each figure against its bulletin date and source.</small>
</dialog>
