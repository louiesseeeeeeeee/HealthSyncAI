<?php

it('clearly identifies the public guided intake as non-AI and non-persistent before submission', function () {
    $this->get(route('patient-check-in'))
        ->assertSee('Guided symptom intake · Not AI')
        ->assertSee('No external AI provider is configured, so no AI summary is generated.')
        ->assertSee('Your original responses are not saved unless you submit this application.')
        ->assertSee('Leaving without submitting does not create a record.')
        ->assertSee('What is your main health concern?')
        ->assertSee('For how many days have you had these concerns?')
        ->assertSee('On a scale from 0 to 10, how severe does it feel to you?')
        ->assertSee('How often does this happen?')
        ->assertSee('seek emergency medical attention now')
        ->assertSee('Do not wait for an appointment or a reply.')
        ->assertSee('Continue to check-in form')
        ->assertSee('No AI summary was generated')
        ->assertSee('name="visit_type"', false)
        ->assertSee('name="symptom_main_complaint"', false)
        ->assertDontSee('name="symptom_summary"', false)
        ->assertDontSee('x-html=', false)
        ->assertDontSee('openai.com')
        ->assertDontSee('api.anthropic.com');
});
