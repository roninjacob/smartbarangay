{{-- Prints the certificate, preparing it first when there is none yet (ReservationDocumentController::printNow). --}}
<form method="POST" action="{{ route('admin.reservations.document.print-now', $reservation) }}" @class([$class ?? ''])>
    @csrf
    <button @class(['btn', $button ?? 'btn-primary']) type="submit" data-saving-label="Preparing…"><x-app-icon name="print"/>{{ $label ?? 'Print now' }}</button>
</form>
