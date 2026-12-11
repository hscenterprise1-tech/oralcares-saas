<?php

/*
|--------------------------------------------------------------------------
| Patient messages in Hindi
|--------------------------------------------------------------------------
|
| The starting wording for a clinic that writes to its patients in Hindi, by
| the same template codes as `clinic_messages.templates`. A code that is not
| here is sent in English.
|
*/

return [
    'appointment_confirmed' => ['subject' => '{{clinic}} में आपका अपॉइंटमेंट', 'content' => 'नमस्ते {{patient}}, {{clinic}} में {{doctor}} के साथ आपका अपॉइंटमेंट {{when}} के लिए पक्का हो गया है।'],
    'appointment_reminder' => ['subject' => 'याद दिलाना: {{clinic}} में अपॉइंटमेंट', 'content' => 'नमस्ते {{patient}}, याद दिला दें कि {{clinic}} में {{doctor}} के साथ आपका अपॉइंटमेंट {{when}} को है।'],
    'appointment_reminder_soon' => ['subject' => '{{clinic}} में जल्द मिलते हैं', 'content' => 'नमस्ते {{patient}}, थोड़ी देर में मिलते हैं। {{clinic}} में {{doctor}} के साथ आपका अपॉइंटमेंट {{when}} को है।'],
    'appointment_rescheduled' => ['subject' => '{{clinic}} में आपका अपॉइंटमेंट बदल गया है', 'content' => 'नमस्ते {{patient}}, {{clinic}} में आपका अपॉइंटमेंट अब {{when}} को {{doctor}} के साथ है।'],
    'appointment_cancelled' => ['subject' => '{{clinic}} में आपका अपॉइंटमेंट रद्द हुआ', 'content' => 'नमस्ते {{patient}}, {{clinic}} में {{when}} का आपका अपॉइंटमेंट रद्द कर दिया गया है। नया समय लेने के लिए हमें फ़ोन करें।'],
    'appointment_missed' => ['subject' => '{{clinic}} में आप नहीं आ पाए', 'content' => 'नमस्ते {{patient}}, {{when}} के अपॉइंटमेंट पर आप नहीं आ पाए। नया समय लेने के लिए {{clinic}} से बात करें।'],
    'birthday_wish' => ['subject' => '{{clinic}} की ओर से जन्मदिन मुबारक', 'content' => 'जन्मदिन मुबारक, {{patient}}! {{clinic}} की पूरी टीम आपके अच्छे स्वास्थ्य की कामना करती है।'],
    'follow_up_reminder' => ['subject' => '{{clinic}} में दोबारा दिखाना है', 'content' => 'नमस्ते {{patient}}, {{doctor}} ने आपको {{when}} को दोबारा दिखाने के लिए कहा था। {{clinic}} में समय बुक कर लें।'],
    'follow_up_due' => ['subject' => '{{clinic}} में आज दिखाना है', 'content' => 'नमस्ते {{patient}}, {{clinic}} में आपका फ़ॉलो-अप आज ({{when}}) है। समय लेने के लिए हमें फ़ोन करें।'],
    'prescription_ready' => ['subject' => '{{clinic}} से आपका पर्चा', 'content' => 'नमस्ते {{patient}}, {{doctor}} का लिखा आपका पर्चा {{number}} तैयार है। कॉपी चाहिए तो {{clinic}} से माँग लें।'],
    'checkin_confirmation' => ['subject' => '{{clinic}} में आपका नंबर लग गया', 'content' => 'नमस्ते {{patient}}, {{clinic}} में आपका नंबर लग गया है। आपका टोकन {{token}} है।'],
    'queue_turn' => ['subject' => '{{clinic}} में आपकी बारी', 'content' => 'नमस्ते {{patient}}, {{clinic}} में अब आपकी बारी है। कृपया अंदर आइए।'],
    'dental_plan_waiting' => ['subject' => '{{clinic}} में आपका इलाज', 'content' => 'नमस्ते {{patient}}, {{clinic}} में आपका इलाज अगली विज़िट का इंतज़ार कर रहा है। अपनी सुविधा का समय बुक कर लें।'],
    'dental_treatment_followup' => ['subject' => '{{clinic}} में अगली विज़िट', 'content' => 'नमस्ते {{patient}}, आपके इलाज का यह हिस्सा पूरा हो गया है। {{clinic}} में अगली विज़िट बुक कर लें।'],
    'dental_procedure_followup' => ['subject' => '{{clinic}} की विज़िट के बाद', 'content' => 'नमस्ते {{patient}}, उम्मीद है {{clinic}} आने के बाद आप ठीक हैं। कोई तकलीफ़ हो तो हमें फ़ोन करें।'],
    'physio_session_reminder' => ['subject' => '{{clinic}} में आपका सेशन', 'content' => 'नमस्ते {{patient}}, याद दिला दें कि {{clinic}} में आपका सेशन {{when}} को है।'],
    'physio_next_session' => ['subject' => '{{clinic}} में अगला सेशन', 'content' => 'नमस्ते {{patient}}, {{clinic}} में आज का सेशन पूरा हुआ। अगला: {{next}}।'],
    'physio_package_balance' => ['subject' => '{{clinic}} में बचे हुए सेशन', 'content' => 'नमस्ते {{patient}}, {{clinic}} में आपके पैकेज के {{remaining}} सेशन बाकी हैं।'],
    'physio_package_expiry' => ['subject' => '{{clinic}} में आपका पैकेज', 'content' => 'नमस्ते {{patient}}, {{clinic}} में आपका पैकेज {{date}} तक चलेगा। बचे हुए सेशन उससे पहले ले लें।'],
    'bill_invoice' => ['subject' => '{{clinic}} से आपका बिल', 'content' => 'नमस्ते {{patient}}, {{clinic}} से {{amount}} का आपका बिल {{number}} तैयार है।'],
    'payment_due' => ['subject' => '{{clinic}} में भुगतान बाकी', 'content' => 'नमस्ते {{patient}}, {{clinic}} में बिल {{number}} के {{amount}} देने बाकी हैं।'],
    'payment_request' => ['subject' => '{{clinic}} में बिल का भुगतान', 'content' => 'नमस्ते {{patient}}, {{clinic}} में आपके बिल के {{amount}} देने बाकी हैं। UPI से इस लिंक पर भुगतान करें: {{link}}'],
    'payment_overdue' => ['subject' => '{{clinic}} में भुगतान काफ़ी समय से बाकी', 'content' => 'नमस्ते {{patient}}, {{clinic}} में बिल {{number}} के {{amount}} की तारीख निकल चुकी है। कृपया हमसे बात करें।'],
    'payment_received' => ['subject' => '{{clinic}} को भुगतान मिला', 'content' => 'नमस्ते {{patient}}, {{clinic}} को {{amount}} मिल गए। बाकी रकम: {{balance}}।'],
    'payment_receipt' => ['subject' => '{{clinic}} से आपकी रसीद', 'content' => 'नमस्ते {{patient}}, {{clinic}} से {{amount}} की रसीद {{number}}। धन्यवाद।'],
    'feedback_request' => ['subject' => '{{clinic}} में आपकी विज़िट कैसी रही?', 'content' => 'नमस्ते {{patient}}, {{clinic}} आने के लिए धन्यवाद। आपका अनुभव कैसा रहा? जवाब लिखकर बताइए।'],
    'report_ready' => ['subject' => '{{clinic}} से आपकी रिपोर्ट', 'content' => 'नमस्ते {{patient}}, आपकी {{test}} की रिपोर्ट डॉक्टर ने देख ली है। बात करने के लिए {{clinic}} से संपर्क करें।'],
    'lab_work_ready' => ['subject' => 'आपका {{work}} {{clinic}} में आ गया', 'content' => 'नमस्ते {{patient}}, आपका {{work}} {{clinic}} में आ गया है। लगवाने के लिए समय बुक कर लें।'],
];
