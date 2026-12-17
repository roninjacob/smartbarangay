SmartBarangay
Barangay Calayo, Nasugbu, Batangas

{!! $email->greeting !!}

@foreach($email->lines as $line)
{!! $line !!}

@endforeach
@if($email->quote)
Message from the barangay office:
{!! $email->quote !!}

@endif
@foreach($email->facts as $label => $value)
{!! $label !!}: {!! $value !!}
@endforeach
@if($email->action && $email->url)

{!! $email->action !!}:
{!! $email->url !!}

@endif
@if($email->secondAction && $email->secondUrl)
{!! $email->secondAction !!}:
{!! $email->secondUrl !!}

@endif
@foreach($email->closing as $line)
{!! $line !!}

@endforeach
--
{!! $email->reason !!}
@if($email->optional)
Change your email preferences: {!! $email::preferencesUrl() !!}
@endif
