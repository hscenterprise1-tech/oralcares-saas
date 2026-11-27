@extends('errors::minimal')

@section('title', __('No access'))
@section('code', '403')
@section('message', __(in_array($exception->getMessage(), ['', 'This action is unauthorized.'], true) ? 'You do not have access' : $exception->getMessage()))
