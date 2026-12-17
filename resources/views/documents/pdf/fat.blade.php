@extends('documents.pdf.layout')

@section('title', config('documents.labels.FAT', 'Form Transfer Fixed Asset IT'))

@section('content')
@include('documents.pdf._form', ['variant' => 'fat'])
@endsection