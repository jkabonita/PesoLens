@extends('layouts.portal')
@section('content')
<div class="page-breadcrumb"><a href="/">Home</a><span>/</span>{{ $pageTitle }}</div>
@if(in_array($topic,['economy','exchange','global','budgets','fuel','source-health']))<h1 class="visually-hidden">{{ $pageTitle }}</h1>@endif
@include('money.sections.'.$topic)
@endsection
