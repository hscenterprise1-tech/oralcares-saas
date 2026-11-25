<?php

use App\LeadStatus;
use App\Models\Lead;
use App\Services\LeadAiCopilotService;
use App\Services\LeadWorkspaceService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('ai copilot service computes buying probability and next best action', function () {
    $copilot = app(LeadAiCopilotService::class);

    $lead = Lead::factory()->create([
        'company_name' => 'Apex Eye Hospital',
        'contact_name' => 'Dr. S. K. Roy',
        'status' => LeadStatus::DemoCompleted,
        'expected_mrr' => 40000,
        'lead_score' => 88,
    ]);

    $analysis = $copilot->analyzeLead($lead);

    expect($analysis)->toHaveKeys(['buyingProbability', 'leadScore', 'riskLevel', 'nextBestAction', 'suggestedReply']);
    expect($analysis['buyingProbability'])->toBeGreaterThan(50);
    expect($analysis['nextBestAction'])->toContain('Quotation');
});

test('lead workspace service returns sales os payload with active lead context', function () {
    $workspace = app(LeadWorkspaceService::class);

    $lead = Lead::factory()->create([
        'company_name' => 'Lifeline Diagnostic Center',
    ]);

    $payload = $workspace->getSalesOsPayload([], $lead->id);

    expect($payload)->toHaveKeys(['metrics', 'pipelineStages', 'leadsList', 'activeLead', 'copilotAnalysis']);
    expect($payload['activeLead']->id)->toBe($lead->id);
    expect($payload['copilotAnalysis'])->not->toBeNull();
});
