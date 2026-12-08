/**
 * @file
 * Password SHOW/HIDE toggle for the NestFlow login page.
 */

(function (Drupal, once) {
  'use strict';

  Drupal.behaviors.nestflowLoginToggle = {
    attach: function (context) {
      once('nf-pass-toggle', '.nf-pass-toggle', context).forEach(function (btn) {
        btn.addEventListener('click', function () {
          const group = btn.closest('.nf-input-group');
          const input = group ? group.querySelector('input[type="password"], input[type="text"]') : null;
          if (!input) {
            return;
          }

          if (input.type === 'password') {
            input.type = 'text';
            btn.textContent = 'HIDE';
            btn.setAttribute('aria-pressed', 'true');
          }
          else {
            input.type = 'password';
            btn.textContent = 'SHOW';
            btn.setAttribute('aria-pressed', 'false');
          }
        });
      });
    }
  };
})(Drupal, once);
