@extends('layout')

@section('title', __('gift::gifts.title') . ' ' . $user->getName())

@section('breadcrumb')
    <nav>
        <ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="/"><i class="fas fa-home"></i></a></li>
            <li class="breadcrumb-item"><a href="/gifts">{{ __('gift::gifts.title') }}</a></li>
            <li class="breadcrumb-item active">{{ __('gift::gifts.title') }} {{ $user->getName() }}</li>
        </ol>
    </nav>
@stop

@section('header')
    <div class="float-end">
        <a class="btn btn-success" href="/gifts?user={{ $user->login }}">{{ __('gift::gifts.send_gift') }}</a>
    </div>

    <h1>{{ __('gift::gifts.title') }} {{ $user->getName() }}</h1>
@stop

@section('content')
    {{-- Свой подарок убирает получатель, чужой — модератор через админку, с записью в журнал --}}
    @php $isOwner = auth()->id() === $user->id; @endphp
    <div class="container-fluid">
        @if ($gifts->isNotEmpty())
            <div class="row">
                @foreach ($gifts as $gift)

                    <div class="col-md-4 col-sm-6">
                        @if ($isOwner || isAdmin(App\Models\User::MODER))
                            <div class="float-end">
                                <form action="{{ route($isOwner ? 'gifts.delete' : 'admin.gifts.delete', ['id' => $gift->id]) }}" method="post" class="d-inline" data-confirm="{{ __('gift::gifts.confirm_delete_gift') }}">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn btn-link p-0" data-bs-toggle="tooltip" title="{{ __('main.delete') }}"><i class="fa fa-times text-muted"></i></button>
                                </form>
                            </div>
                        @endif

                        <img src="{{ $gift->gift->path }}" alt="{{ $gift->gift->name }}"><br>
                            {{ __('main.sent') }}: {{ $gift->sendUser->getProfile() }}
                            <small class="section-date text-muted fst-italic">{{ dateFixed($gift->created_at) }}</small><br>

                        @if ($gift->text)
                            {{ renderHtml($gift->text) }}
                        @endif
                    </div>
                @endforeach
            </div>
        @else
            {{ showError(__('gift::gifts.empty_gifts')) }}
        @endif
    </div>
@stop
