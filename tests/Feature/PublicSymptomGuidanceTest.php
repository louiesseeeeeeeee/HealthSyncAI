<?php

it('clearly identifies the public guided intake as non-AI and non-persistent before submission', function () {
    $response = $this->get(route('patient-check-in'));

    $response
        ->assertSee('Guided symptom intake · Not AI')
        ->assertSee('No external AI provider is configured, so responses are guided prompts—not AI-generated advice or summaries.')
        ->assertSee('Your answers stay in this page and are not saved unless you submit the check-in form with consent.')
        ->assertSee('Leaving without submitting does not create a record.')
        ->assertSee('Start Conversation')
        ->assertSee('What is your main health concern?')
        ->assertSee('When did this begin?')
        ->assertSee('For how many days have you experienced this concern?')
        ->assertSee('On a scale from 0 to 10, how severe does it feel to you?')
        ->assertSee('How often does this happen?')
        ->assertSee('seek emergency medical attention now')
        ->assertSee('Do not wait for an appointment or a reply.')
        ->assertSee('Continue to check-in form')
        ->assertSee('No AI summary was generated')
        ->assertSee('Skip assistant — Go to check-in form')
        ->assertSee('name="visit_type"', false)
        ->assertSee('name="symptom_main_complaint"', false)
        ->assertSee('name="symptom_started_when"', false)
        ->assertDontSee('name="symptom_summary"', false)
        ->assertDontSee('x-html=', false)
        ->assertDontSee('openai.com')
        ->assertDontSee('api.anthropic.com');

    $assistantPosition = strpos($response->getContent(), 'id="guided-intake-heading"');
    $formPosition = strpos($response->getContent(), 'id="patient-check-in-form"');

    expect($assistantPosition)->toBeLessThan($formPosition);

    $this->assertDatabaseCount('check_ins', 0);
    $this->assertDatabaseCount('patients', 0);
});
