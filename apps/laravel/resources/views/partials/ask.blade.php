<dialog id="ask-dialog" aria-labelledby="ask-title">
    <div class="data-heading"><h2 id="ask-title">@include('partials.icon',['name'=>'spark']) Ask PesoLens</h2><button aria-label="Close answers" type="button" data-close-ask>@include('partials.icon',['name'=>'close'])</button></div>
    <p>Find figures in Philippine budget documents, BSP bulletins and published indicators.</p>
    <form id="ask-form"><input aria-label="Question" placeholder="How much goes to education?" maxlength="180" minlength="2" required autocomplete="off"><button aria-label="Find answer" type="submit">@include('partials.icon',['name'=>'arrow'])</button></form>
    <div class="samples">@foreach(['Education budget','Health vs education','Inflation rate','USD to PHP'] as $question)<button type="button">{{ $question }}</button>@endforeach</div>
    <div id="answer" role="status" aria-live="polite"></div>
    <small>Answers use saved public records. Check the date and original source before using a figure.</small>
</dialog>
