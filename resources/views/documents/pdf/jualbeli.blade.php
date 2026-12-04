@extends('documents.pdf.layout')

@section('title', 'Berita Acara Jual Beli Aset IT antar PT')

@section('content')
@include('documents.pdf._form', ['variant' => 'jualbeli'])
@endsection
