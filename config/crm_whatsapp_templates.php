<?php

/*
|--------------------------------------------------------------------------
| WhatsApp templates the CRM sends by name
|--------------------------------------------------------------------------
|
| Business-initiated WhatsApp messages must use a template Meta has approved.
| The CRM looks each of these up by exact name, so a template with another name
| is invisible to it and the message is logged but never sent.
|
| `variables` are the values the CRM fills in, in order ({{1}}, {{2}}, ...).
| `examples` are the sample values Meta insists on when reviewing. Changing a
| variable's meaning here means changing the code that fills it in.
|
*/

return [

    'demo_reminder_client' => [
        'label' => 'Demo reminder to the client',
        'purpose' => 'Sent on the morning of a demo or meeting, to the person being met.',
        'category' => 'UTILITY',
        'body' => 'Hello {{1}}, this is a reminder that your OralCares demo is scheduled for {{2}}. Meeting details: {{3}}. We look forward to meeting you.',
        'variables' => ['Client name', 'Date and time', 'Meeting link or place'],
        'examples' => ['Dr. Sharma', '24 Nov 2026, 11:00 AM', 'https://meet.example.com/abc'],
        'buttons' => [],
    ],

    'demo_reminder_rep' => [
        'label' => 'Demo digest to the sales rep',
        'purpose' => 'Sent to a rep on the morning they have demos, with how many and when the first is.',
        'category' => 'UTILITY',
        'body' => 'Hello {{1}}, you have {{2}} demo(s) today. The first one is at {{3}}. Open OralCares for the details.',
        'variables' => ['Rep name', 'Number of demos', 'First demo time'],
        'examples' => ['Asha', '2', '11:00 AM'],
        'buttons' => [],
    ],

    'rep_daily_agenda' => [
        'label' => 'Daily agenda to the sales rep',
        'purpose' => 'Sent each morning with the rep\'s demos, trials and overdue follow-ups in one line.',
        'category' => 'UTILITY',
        'body' => 'Good morning {{1}}. Your day: {{2}}.',
        'variables' => ['Rep name', 'Summary of the day'],
        'examples' => ['Asha', '2 demos · 1 trial ending · 3 follow-ups overdue'],
        'buttons' => [],
    ],

    'attendance_reminder' => [
        'label' => 'Attendance reminder to staff',
        'purpose' => 'Sent to a staff member who is expected at work and has not checked in.',
        'category' => 'UTILITY',
        'body' => 'Hello {{1}}, you have not checked in today. Office started at {{2}}. Please check in on OralCares or apply for leave.',
        'variables' => ['Staff name', 'Office start time'],
        'examples' => ['Asha', '9:30 AM'],
        'buttons' => [],
    ],

    'demo_feedback_request' => [
        'label' => 'Feedback request after a demo',
        'purpose' => 'Sent after a demo is completed. The client taps one of three buttons and the answer is saved on the deal.',
        'category' => 'UTILITY',
        'body' => 'Hello {{1}}, thank you for attending the OralCares demo. How was it for you?',
        'variables' => ['Client name'],
        'examples' => ['Dr. Sharma'],
        'buttons' => ['Excellent', 'Good', 'Needs improvement'],
    ],

    'quotation_shared' => [
        'label' => 'Quotation shared with the client',
        'purpose' => 'Sent when a quotation is sent, with a link to open and download it.',
        'category' => 'UTILITY',
        'body' => 'Hello {{1}}, your OralCares quotation {{2}} is ready. You can view and download it here: {{3}} . Reply to this message if you have any questions.',
        'variables' => ['Client name', 'Quotation number', 'Link to the quotation'],
        'examples' => ['Dr. Sharma', 'QT-2026-0042', 'https://oralcares.example/q/abc123'],
        'buttons' => [],
    ],

    'lead_welcome' => [
        'label' => 'Welcome to a new enquiry',
        'purpose' => 'Sent a moment after an enquiry arrives by itself. Says who will call, and asks for the clinic address when the deal has none.',
        'category' => 'UTILITY',
        'body' => 'Namaste {{1}}, thank you for your interest in OralCares. {{2}} will call you shortly. {{3}} Thank you.',
        'variables' => ['Client name', 'Who will call', 'Next step (address request or a closing line)'],
        'examples' => ['Dr. Sharma', 'Asha from our team', 'To plan your demo, please reply with your clinic address.'],
        'buttons' => [],
    ],

    'quotation_nudge' => [
        'label' => 'Reminder about an unanswered quotation',
        'purpose' => 'Sent a few days after a quotation went out with no reply, with the link to open it again.',
        'category' => 'UTILITY',
        'body' => 'Namaste {{1}}, just checking you received our quotation {{2}}. You can review it here: {{3}} . Reply here if you would like to go ahead or have any questions.',
        'variables' => ['Client name', 'Quotation number', 'Link to the quotation'],
        'examples' => ['Dr. Sharma', 'QT-2026-0042', 'https://oralcares.example/q/abc123'],
        'buttons' => [],
    ],

    /*
    | The trial messages all fill the same two values, so their meaning stays the
    | same whichever one is sent: {{1}} the client, {{2}} the date that matters
    | for that message (when the trial ends, or when access ends).
    */

    'trial_created' => [
        'label' => 'Trial scheduled',
        'purpose' => 'Sent when a trial is set up for the client.',
        'category' => 'UTILITY',
        'body' => 'Hello {{1}}, your OralCares trial has been scheduled and runs until {{2}}. We will share your access details shortly.',
        'variables' => ['Client name', 'Trial end date'],
        'examples' => ['Dr. Sharma', '08 Dec 2026'],
        'buttons' => [],
    ],

    'trial_started' => [
        'label' => 'Trial is live',
        'purpose' => 'Sent when the trial becomes active.',
        'category' => 'UTILITY',
        'body' => 'Hello {{1}}, your OralCares trial is now active until {{2}}. Your access details have been set up.',
        'variables' => ['Client name', 'Trial end date'],
        'examples' => ['Dr. Sharma', '08 Dec 2026'],
        'buttons' => [],
    ],

    'trial_extended' => [
        'label' => 'Trial extended',
        'purpose' => 'Sent when a trial is given more time.',
        'category' => 'UTILITY',
        'body' => 'Hello {{1}}, your OralCares trial has been extended to {{2}}. Enjoy exploring the features.',
        'variables' => ['Client name', 'New trial end date'],
        'examples' => ['Dr. Sharma', '15 Dec 2026'],
        'buttons' => [],
    ],

    'trial_ending_soon' => [
        'label' => 'Trial ending soon',
        'purpose' => 'Sent a few days before the trial ends, to offer a call about plans.',
        'category' => 'UTILITY',
        'body' => 'Hello {{1}}, your OralCares trial ends on {{2}}. Shall we set up a call to talk through plans?',
        'variables' => ['Client name', 'Trial end date'],
        'examples' => ['Dr. Sharma', '08 Dec 2026'],
        'buttons' => [],
    ],

    'trial_ending_tomorrow' => [
        'label' => 'Trial ends tomorrow',
        'purpose' => 'Sent the day before the trial ends.',
        'category' => 'UTILITY',
        'body' => 'Hello {{1}}, your OralCares trial ends tomorrow ({{2}}). Reply to discuss plans or ask us anything.',
        'variables' => ['Client name', 'Trial end date'],
        'examples' => ['Dr. Sharma', '08 Dec 2026'],
        'buttons' => [],
    ],

    'trial_expired' => [
        'label' => 'Trial completed',
        'purpose' => 'Sent when the trial period is over, to offer a quotation.',
        'category' => 'UTILITY',
        'body' => 'Hello {{1}}, your OralCares trial completed on {{2}}. We would be happy to prepare a plan quotation for your clinic.',
        'variables' => ['Client name', 'Trial end date'],
        'examples' => ['Dr. Sharma', '08 Dec 2026'],
        'buttons' => [],
    ],

    'trial_grace_started' => [
        'label' => 'Trial over, access continues',
        'purpose' => 'Sent when the trial ends and the client still has full access for the grace period.',
        'category' => 'UTILITY',
        'body' => 'Hello {{1}}, your OralCares trial period ended on {{2}}, and you still have full access for 7 more days. Reply any time and we will help you choose a plan.',
        'variables' => ['Client name', 'Trial end date'],
        'examples' => ['Dr. Sharma', '08 Dec 2026'],
        'buttons' => [],
    ],

    'trial_grace_ending' => [
        'label' => 'Access ends tomorrow',
        'purpose' => 'Sent the day before the grace period ends.',
        'category' => 'UTILITY',
        'body' => 'Hello {{1}}, your OralCares access ends tomorrow. Reply today and we will keep your clinic set up exactly as you have it. Trial ended on {{2}}.',
        'variables' => ['Client name', 'Trial end date'],
        'examples' => ['Dr. Sharma', '08 Dec 2026'],
        'buttons' => [],
    ],

    'trial_lapsed' => [
        'label' => 'Trial access has ended',
        'purpose' => 'Sent once access has stopped. Reassures the client their setup is safe.',
        'category' => 'UTILITY',
        'body' => 'Hello {{1}}, your OralCares trial access (ended {{2}}) has now closed. Your clinic setup is safe — reply and we can restore access straight away.',
        'variables' => ['Client name', 'Trial end date'],
        'examples' => ['Dr. Sharma', '08 Dec 2026'],
        'buttons' => [],
    ],

];
