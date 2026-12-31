@extends('admin/settings/layout')

@section('title', __('forum::forums.settings'))

@section('breadcrumb')
    <nav>
        <ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="/"><i class="fas fa-home"></i></a></li>
            <li class="breadcrumb-item"><a href="{{ route('admin.index') }}">{{ __('index.panel') }}</a></li>
            <li class="breadcrumb-item"><a href="{{ route('admin.modules.index') }}">{{ __('index.modules') }}</a></li>
            <li class="breadcrumb-item"><a href="{{ route('admin.modules.module', ['module' => 'forum']) }}">{{ __('admin.modules.module') }} {{ __('forum::forums.forums') }}</a></li>
            <li class="breadcrumb-item active">{{ __('forum::forums.settings') }}</li>
        </ol>
    </nav>
@stop

@section('settings')
<form action="{{ route('forum.settings.update') }}" method="post">
    @csrf
    <div class="mb-3{{ hasError('sets.forumtem') }}">
        <label for="forumtem" class="form-label">{{ __('forum::forums.topics_per_page') }}:</label>
        <input type="number" class="form-control" id="forumtem" name="sets[forumtem]" maxlength="2" value="{{ old('sets.forumtem', $settings['forumtem']) }}" required>
        <div class="invalid-feedback">{{ textError('sets.forumtem') }}</div>
    </div>

    <div class="mb-3{{ hasError('sets.forumpost') }}">
        <label for="forumpost" class="form-label">{{ __('forum::forums.posts_per_page') }}:</label>
        <input type="number" class="form-control" id="forumpost" name="sets[forumpost]" maxlength="2" value="{{ old('sets.forumpost', $settings['forumpost']) }}" required>
        <div class="invalid-feedback">{{ textError('sets.forumpost') }}</div>
    </div>

    <div class="mb-3{{ hasError('sets.forum_point') }}">
        <label for="forum_point" class="form-label">{{ __('forum::forums.forum_point') }}:</label>
        <input type="number" class="form-control" id="forum_point" name="sets[forum_point]" maxlength="2" value="{{ old('sets.forum_point', $settings['forum_point']) }}" required>
        <div class="invalid-feedback">{{ textError('sets.forum_point') }}</div>
    </div>

    <div class="mb-3{{ hasError('sets.forum_money') }}">
        <label for="forum_money" class="form-label">{{ __('forum::forums.forum_money') }}:</label>
        <input type="number" class="form-control" id="forum_money" name="sets[forum_money]" maxlength="2" value="{{ old('sets.forum_money', $settings['forum_money']) }}" required>
        <div class="invalid-feedback">{{ textError('sets.forum_money') }}</div>
    </div>

    <div class="mb-3">
        <label for="forum_title_min" class="form-label">{{ __('forum::forums.forum_title_length') }}:</label>
        <div class="d-flex gap-2">
            <input type="number" class="form-control{{ hasError('sets.forum_title_min') }}" id="forum_title_min" name="sets[forum_title_min]" value="{{ old('sets.forum_title_min', $settings['forum_title_min']) }}" placeholder="{{ __('main.min') }}" required>
            <input type="number" class="form-control{{ hasError('sets.forum_title_max') }}" name="sets[forum_title_max]" value="{{ old('sets.forum_title_max', $settings['forum_title_max']) }}" placeholder="{{ __('main.max') }}" required>
        </div>
        <div class="invalid-feedback d-block">
            <div>{{ textError('sets.forum_title_min') }}</div>
            <div>{{ textError('sets.forum_title_max') }}</div>
        </div>
    </div>

    <div class="mb-3">
        <label for="forum_note_min" class="form-label">{{ __('forum::forums.forum_note_length') }}:</label>
        <div class="d-flex gap-2">
            <input type="number" class="form-control{{ hasError('sets.forum_note_min') }}" id="forum_note_min" name="sets[forum_note_min]" value="{{ old('sets.forum_note_min', $settings['forum_note_min']) }}" placeholder="{{ __('main.min') }}" required>
            <input type="number" class="form-control{{ hasError('sets.forum_note_max') }}" name="sets[forum_note_max]" value="{{ old('sets.forum_note_max', $settings['forum_note_max']) }}" placeholder="{{ __('main.max') }}" required>
        </div>
        <div class="invalid-feedback d-block">
            <div>{{ textError('sets.forum_note_min') }}</div>
            <div>{{ textError('sets.forum_note_max') }}</div>
        </div>
    </div>

    <div class="mb-3">
        <label for="forum_text_min" class="form-label">{{ __('forum::forums.forum_text_length') }}:</label>
        <div class="d-flex gap-2">
            <input type="number" class="form-control{{ hasError('sets.forum_text_min') }}" id="forum_text_min" name="sets[forum_text_min]" value="{{ old('sets.forum_text_min', $settings['forum_text_min']) }}" placeholder="{{ __('main.min') }}" required>
            <input type="number" class="form-control{{ hasError('sets.forum_text_max') }}" name="sets[forum_text_max]" value="{{ old('sets.forum_text_max', $settings['forum_text_max']) }}" placeholder="{{ __('main.max') }}" required>
        </div>
        <div class="invalid-feedback d-block">
            <div>{{ textError('sets.forum_text_min') }}</div>
            <div>{{ textError('sets.forum_text_max') }}</div>
        </div>
    </div>

    <div class="mb-3">
        <label for="forum_category_min" class="form-label">{{ __('forum::forums.forum_category_length') }}:</label>
        <div class="d-flex gap-2">
            <input type="number" class="form-control{{ hasError('sets.forum_category_min') }}" id="forum_category_min" name="sets[forum_category_min]" value="{{ old('sets.forum_category_min', $settings['forum_category_min']) }}" placeholder="{{ __('main.min') }}" required>
            <input type="number" class="form-control{{ hasError('sets.forum_category_max') }}" name="sets[forum_category_max]" value="{{ old('sets.forum_category_max', $settings['forum_category_max']) }}" placeholder="{{ __('main.max') }}" required>
        </div>
        <div class="invalid-feedback d-block">
            <div>{{ textError('sets.forum_category_min') }}</div>
            <div>{{ textError('sets.forum_category_max') }}</div>
        </div>
    </div>

    <div class="mb-3">
        <label for="forum_description_min" class="form-label">{{ __('forum::forums.forum_description_length') }}:</label>
        <div class="d-flex gap-2">
            <input type="number" class="form-control{{ hasError('sets.forum_description_min') }}" id="forum_description_min" name="sets[forum_description_min]" value="{{ old('sets.forum_description_min', $settings['forum_description_min']) }}" placeholder="{{ __('main.min') }}" required>
            <input type="number" class="form-control{{ hasError('sets.forum_description_max') }}" name="sets[forum_description_max]" value="{{ old('sets.forum_description_max', $settings['forum_description_max']) }}" placeholder="{{ __('main.max') }}" required>
        </div>
        <div class="invalid-feedback d-block">
            <div>{{ textError('sets.forum_description_min') }}</div>
            <div>{{ textError('sets.forum_description_max') }}</div>
        </div>
    </div>

    <div class="mb-3{{ hasError('sets.editforumpoint') }}">
        <label for="editforumpoint" class="form-label">{{ __('forum::forums.editforumpoint') }}:</label>
        <input type="number" class="form-control" id="editforumpoint" name="sets[editforumpoint]" maxlength="6" value="{{ old('sets.editforumpoint', $settings['editforumpoint']) }}" required>
        <div class="invalid-feedback">{{ textError('sets.editforumpoint') }}</div>
    </div>

    <div class="form-check form-switch mb-3">
        <input type="hidden" value="0" name="sets[forum_merge_posts]">
        <input type="checkbox" role="switch" class="form-check-input" value="1" name="sets[forum_merge_posts]" id="forum_merge_posts"{{ old('sets.forum_merge_posts', $settings['forum_merge_posts']) ? ' checked' : '' }}>
        <label class="form-check-label" for="forum_merge_posts">{{ __('forum::forums.forum_merge_posts') }}</label>
    </div>

    <div class="form-check form-switch mb-3">
        <input type="hidden" value="0" name="sets[feed_topics_show]">
        <input type="checkbox" role="switch" class="form-check-input" value="1" name="sets[feed_topics_show]" id="feed_topics_show"{{ ! empty($settings['feed_topics_show']) ? ' checked' : '' }}>
        <label class="form-check-label" for="feed_topics_show">{{ __('forum::forums.feed_topics_show') }}</label>
    </div>

    <div class="mb-3{{ hasError('sets.feed_topics_rating') }}">
        <label for="feed_topics_rating" class="form-label">{{ __('forum::forums.feed_topics_rating') }}:</label>
        <input type="number" class="form-control" id="feed_topics_rating" name="sets[feed_topics_rating]" maxlength="4" value="{{ old('sets.feed_topics_rating', $settings['feed_topics_rating']) }}" required>
        <div class="invalid-feedback">{{ textError('sets.feed_topics_rating') }}</div>
    </div>

    <button class="btn btn-primary">{{ __('main.save') }}</button>
</form>

@stop
