{{--
    The amount in words, in the Indian system, as printed beside the sums.

    Expects: $words (the figure to spell out), optional $wordsLabel.
--}}
<div class="words">
    <div class="k">{{ $wordsLabel ?? 'Amount in words' }}</div>
    <div class="t">{{ \App\Support\AmountInWords::rupees($words) }}</div>
</div>
