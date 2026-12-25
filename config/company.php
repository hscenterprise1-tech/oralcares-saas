<?php

return [

    /*
     * Small approvals that need nobody. Both are OFF (0) until the owner sets a figure: they decide what the
     * company will let through unchecked, so the system does not choose it. Whoever it concerns is told on the record,
     * and the history says it was automatic.
     *
     * An expense claim up to this amount, in rupees, is approved as it is submitted.
     */
    'auto_approve_expense_up_to' => (float) env('COMPANY_AUTO_APPROVE_EXPENSE_UP_TO', 0),

    /*
     * Leave of up to this many days is approved as it is requested, when the employee has the days. Longer leave,
     * and leave without the days, still goes to a person.
     */
    'auto_approve_leave_up_to_days' => (float) env('COMPANY_AUTO_APPROVE_LEAVE_UP_TO_DAYS', 0),

];
