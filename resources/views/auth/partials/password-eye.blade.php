<button type="button" class="gdh-auth-show" aria-label="Show password" aria-pressed="false"
        aria-controls="{{ $inputId }}" @click="visible = !visible" :aria-pressed="visible.toString()"
        :aria-label="visible ? 'Hide password' : 'Show password'">
    <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round">
        <path d="M2 12Q12 -3 22 12Q12 27 2 12Z"/>
        <circle cx="12" cy="12" r="3"/>
        <path class="eye-slash" d="M3 3L21 21"/>
    </svg>
</button>
