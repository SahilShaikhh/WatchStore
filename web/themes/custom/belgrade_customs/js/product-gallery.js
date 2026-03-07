(function ($, Drupal, once) {
  Drupal.behaviors.productGallery = {
    attach: function (context, settings) {
      // Modern Drupal 10 'once' usage: once(id, selector, context)
      // We attach the listener to the gallery container itself.
      once('productGalleryInit', '.product-gallery', context).forEach(function (gallery) {
        const $gallery = $(gallery);

        // Click handler with delegation for thumbnails
        $gallery.on('click', '.product-gallery__thumbnail-item', function (e) {
          e.preventDefault();
          const $thumb = $(this);
          const largeImgUrl = $thumb.attr('data-large-img');
          
          // Find the main image inside the gallery
          const $mainImg = $gallery.find('.product-gallery__main img').first();
          
          if (largeImgUrl && $mainImg.length) {
            // 1. Update the main image source
            $mainImg.attr('src', largeImgUrl);
            
            // 2. If it has a srcset (responsive images), we must clear it 
            // so the new src takes precedence
            $mainImg.removeAttr('srcset');
            
            // 3. Update parent link if it exists (for lightboxes)
            const $mainLink = $mainImg.closest('a');
            if ($mainLink.length) {
              $mainLink.attr('href', largeImgUrl);
            }
            
            // 4. Update active classes
            $gallery.find('.product-gallery__thumbnail-item').removeClass('active');
            $thumb.addClass('active');
          }
        });
      });

      // Ensure the first thumbnail is active on load/AJAX refresh
      $('.product-gallery', context).each(function () {
        const $thumbs = $(this).find('.product-gallery__thumbnail-item');
        if ($thumbs.length && ! $thumbs.filter('.active').length) {
          $thumbs.first().addClass('active');
        }
      });
    }
  };
})(jQuery, Drupal, once);
