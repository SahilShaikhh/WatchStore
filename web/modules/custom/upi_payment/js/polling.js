(function ($, Drupal, drupalSettings) {
  Drupal.behaviors.upiPolling = {
    attach: function (context, settings) {
      // Only execute if upiPayment settings are present.
      if (typeof drupalSettings.upiPayment === 'undefined') {
        return;
      }

      var $statusDiv = $('#upi-payment-status', context);
      
      // Prevent multiple intervals if attach runs multiple times
      if ($statusDiv.hasClass('polling-started')) {
        return;
      }
      $statusDiv.addClass('polling-started');

      // Hide the complete purchase button so the user must wait for QR verification.
      $statusDiv.closest('form').find('#edit-actions-next').hide();
      $statusDiv.closest('form').find('.form-actions input[type="submit"]').hide();

      var attempt = 1;
      var maxAttempts = 3;
      var verifyUrl = drupalSettings.upiPayment.verifyUrl;

      function checkPaymentStatus() {
        if (attempt > maxAttempts) {
          $statusDiv.html('We could not verify your payment automatically. If money was deducted, please contact support with your transaction ID.');
          $statusDiv.removeClass('messages--warning').addClass('messages--error');
          return;
        }

        $statusDiv.html('Waiting for your payment... (Attempt ' + attempt + ' of ' + maxAttempts + ')');

        $.ajax({
          url: verifyUrl,
          method: 'POST',
          dataType: 'json',
          success: function (response) {
            console.log('Payment verification response:', response);
            if (response.status === 'success') {
              // Payment received! 
              // Create a big visual notification so the user knows it succeeded!
              $statusDiv.html('<h3 style="color: green;">✔️ Payment Received Successfully!</h3><p>Verifying secure transaction and redirecting...</p>');
              $statusDiv.removeClass('messages--warning').addClass('messages--status');
              
              // Wait 3 seconds so the user can visibly read the success message
              setTimeout(function() {
                 // Do not auto-submit the form, as it causes OrderVersionMismatchException!
                 // Instead, simply reload the page. Drupal Commerce will realize the order 
                 // is 'placed' and automatically ferry the user to the Order Complete receipt page.
                 window.location.reload();
              }, 3000);
              
            } else {
              // Payment not yet received. Wait 10 seconds and try again.
              attempt++;
              setTimeout(checkPaymentStatus, 10000); 
            }
          },
          error: function (e) {
            console.error('Payment verification error:', e);
            // General error, try again.
            attempt++;
            setTimeout(checkPaymentStatus, 10000);
          }
        });
      }

      // Start the very first check after 10 seconds.
      setTimeout(checkPaymentStatus, 10000);
    }
  };
})(jQuery, Drupal, drupalSettings);
