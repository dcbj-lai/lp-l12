@php($terms = \App\Support\FacilityRoomTerms::current())
<x-layouts.facilities :title="$terms['title']" :subtitle="$terms['subtitle']" :public-page="true">
    <article class="facility-card facility-stack">
        @include('public.resources.room-terms-content', ['termsBody' => $terms['body'], 'termsFormat' => $terms['format']])
    </article>
</x-layouts.facilities>
