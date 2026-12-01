<?php

namespace App\Mail;

use App\Models\{FacilityRequesterRevision, ResourceReservation};
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class FacilityReservationRevised extends Mailable
{
    use Queueable, SerializesModels, Concerns\HasFacilityRequesterActions;

    public function __construct(public ResourceReservation $reservation, public FacilityRequesterRevision $revision) {}

    public function build()
    {
        return $this->subject('Reservation revised — approval required: '.$this->reservation->title)
            ->view('emails.resource-booking.revised', ['requesterActions' => $this->requesterActionData($this->reservation->id)]);
    }
}
