@extends('layouts.portal')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/about.css') }}">
@endpush

@section('content')
<article class="about-project">
    <div class="page-breadcrumb"><a href="/">Home</a><span>/</span>About PesoLens</div>
    <div class="about-intro">
        <div class="about-story">
            <span class="eyebrow">ABOUT PESOLENS</span>
            <h1>Where does your <em>peso go?</em></h1>
            <p>What share of the national budget goes to education? How much of a paycheck reaches your wallet? PesoLens brings Philippine budget documents, wage orders and prices together so you can check both.</p>
            <p>Start with your region and your paid workdays. Compare your monthly pay with household costs, then follow the figures back to the agencies that published them.</p>
            <a class="about-action" href="/wages">Explore wages by region @include('partials.icon', ['name' => 'arrow'])</a>
        </div>
        <figure class="about-portrait">
            <img src="{{ asset('assets/developer.webp') }}" alt="Portrait of Jancee Kenn Abonita" width="960" height="1024" fetchpriority="high">
            <figcaption><span>PESOLENS DEVELOPER</span><strong>Jancee Kenn Abonita</strong></figcaption>
        </figure>
    </div>
    <section class="about-method" aria-labelledby="about-method-title">
        <h2 id="about-method-title">Behind the numbers</h2>
        <div>
            <p>Jancee Kenn Abonita developed PesoLens as an independent project. The calculators use published rules. For example, the take-home pay calculator shows income tax and contributions separately so you can see how each deduction changes your pay.</p>
            <p>Ask PesoLens matches English and Filipino terms to public records. It uses the period and budget stage to select figures and links each answer to the original publication. For some questions, it sends Groq the matched public facts, language and request type to write a short summary. The original question stays with PesoLens. AI summaries can make mistakes.</p>
            <p>Each source has its own release schedule. A check date tells you when PesoLens last looked. The effective date tells you when a rate applies. If an update fails, the last verified figures stay available.</p>
            <a href="/sources">View sources and check dates @include('partials.icon', ['name' => 'arrow'])</a>
        </div>
    </section>
</article>
@endsection
