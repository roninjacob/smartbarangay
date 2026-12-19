<?php

namespace Tests\Support;

trait ReviewsClosures
{
    private function saveReviewedClosure(array $data)
    {
        $preview = $this->post(route('admin.schedules.closures.impact'), $data);
        if ($preview->status() === 200) {
            $data['impact_revision'] = $preview->viewData('revision');
        }

        return $this->post(route('admin.schedules.closures.store'), $data);
    }
}
