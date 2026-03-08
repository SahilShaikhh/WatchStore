(function (Drupal, once) {

  Drupal.behaviors.mobileMenu = {
    attach: function (context) {

      once('mobileMenuInit', context.querySelectorAll('.mobile-menu-button')).forEach(function (button) {

        const menu = document.querySelector('.mobile-fullscreen-menu');
        const close = document.querySelector('.mobile-menu-close');
        const container = document.querySelector('.mobile-menu-content');

        /* Fetch menu from Drupal */
        fetch('/mobile-menu-json')
          .then(response => response.json())
          .then(data => {

            let html = '<ul>';

            data.forEach(item => {
              html += `<li><a href="${item.url}">${item.title}</a></li>`;
            });

            html += '</ul>';

            container.innerHTML = html;

          });

        button.addEventListener('click', function () {
          menu.classList.add('active');
        });

        if (close) {
          close.addEventListener('click', function () {
            menu.classList.remove('active');
          });
        }

      });

    }
  };

})(Drupal, once);