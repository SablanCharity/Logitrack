<h1>Capstone file access request {{ ucfirst($accessRequest->status) }}</h1>

<p>Hello {{ $accessRequest->instructor?->first_name }},</p>

<p>Your request to access the
    {{ ['study' => 'Full Study', 'manual' => 'System Manual', 'system' => 'System Files ZIP', 'mentee-form' => 'Mentee Form'][$accessRequest->file_key] ?? 'requested file' }}
    for <strong>{{ $accessRequest->submission?->title }}</strong> was {{ $accessRequest->status }} by an administrator.
</p>

@if($accessRequest->status === 'approved')
    <p>You can now sign in to LogiTrack and preview the file from your assigned student submission.</p>
@else
    <p>The file remains unavailable. Contact an administrator if you need more information.</p>
@endif
