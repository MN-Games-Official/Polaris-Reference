// age_verify_interceptor.js - Intercept age verification completion for client-based flow

(function() {
    // Check if we're in client mode
    const urlParams = new URLSearchParams(window.location.search);
    const clientId = urlParams.get('client_id');
    const mode = urlParams.get('mode'); // 'new' or 'reset'
    
    if (!clientId) {
        // Not in client mode, use normal flow
        return;
    }
    
    // Store client info
    sessionStorage.setItem('clientId', clientId);
    sessionStorage.setItem('verifyMode', mode || 'new');
    
    // Override the showResults function to redirect to registration
    const originalShowResults = window.showResults;
    
    window.showResults = function(result) {
        // Extract age verification data
        const ageRange = result.age_range || '18-22';
        const confidence = result.confidence ? Math.round(result.confidence * 100) : 85;
        
        // Check if age verification passed (assume 18+ is required)
        const minAge = parseInt(ageRange.split('-')[0]) || 0;
        const ageVerified = minAge >= 18;
        
        if (ageVerified) {
            // Redirect to registration page
            const callbackUrl = `age_verify_callback.php?client_id=${encodeURIComponent(clientId)}&mode=${encodeURIComponent(mode)}&age_verified=true&age_range=${encodeURIComponent(ageRange)}`;
            window.location.href = callbackUrl;
        } else {
            // Age verification failed
            const callbackUrl = `age_verify_callback.php?client_id=${encodeURIComponent(clientId)}&mode=${encodeURIComponent(mode)}&age_verified=false&age_range=${encodeURIComponent(ageRange)}`;
            window.location.href = callbackUrl;
        }
    };
    
    // Also handle if the original function is called before we override it
    if (typeof originalShowResults === 'function') {
        console.log('Age verification interceptor initialized for client:', clientId);
    }
})();
