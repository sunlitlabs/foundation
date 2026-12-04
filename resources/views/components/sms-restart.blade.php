{{-- For someone who texted STOP: the one way back. Show it next to "Texts are off" when $consent->optedOutByText(). --}}
<span {{ $attributes }}>{{ app(\Sunlit\Foundation\Sms\Sms::class)->restartInstruction() }}</span>
