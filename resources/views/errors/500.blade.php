<div style="padding: 2rem; font-family: monospace; color: #991b1b; background: #fef2f2; border: 2px solid #fca5a5; border-radius: 0.75rem; margin: 1rem;">
    <h2 style="margin: 0 0 0.5rem;">500 Error Details:</h2>
    <p style="margin: 0; font-weight: bold;">{{ isset($exception) ? $exception->getMessage() : 'Unknown Error' }}</p>
    <p style="margin: 0.5rem 0 0; font-size: 0.85rem;">{{ isset($exception) ? $exception->getFile() . ':' . $exception->getLine() : '' }}</p>
</div>
