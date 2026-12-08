<x-mail::message>
{{ __('Hello :name,', ['name' => $contact->name]) }}

{{ $body }}

{{ __('Best regards,') }}<br>
{{ $senderName }}<br>
{{ setting('site_name', config('app.name')) }}

<x-mail::panel>
**{{ __('Your message on :date:', ['date' => $contact->created_at->translatedFormat('d M Y')]) }}**<br>
{{ \Illuminate\Support\Str::limit($contact->message, 600) }}
</x-mail::panel>
</x-mail::message>
