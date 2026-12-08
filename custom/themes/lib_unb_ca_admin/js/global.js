/**
 * @file
 * UNB Libraries Admin behaviors.
 */

((Drupal, once) => {
  Drupal.behaviors.libUnbCaAdmin = {
    attach(context) {
      if (!('ResizeObserver' in window)) {
        return;
      }

      // CKEditor CodeMirror only draws the lines it thinks are visible, so
      // redraw it when the drag handle on the CKEditor 5 wrapper changes
      // size. CKEditor 5 is created asynchronously, after this behavior runs,
      // so watch the parent of the original textarea: it holds the editor and
      // grows or shrinks with it.
      const observer = new ResizeObserver((entries) => {
        entries.forEach(({ target }) => {
          target.querySelectorAll('.CodeMirror').forEach((element) => {
            if (element.CodeMirror) {
              element.CodeMirror.refresh();
            }
          });
        });
      });

      once(
        'lib-unb-ca-admin-cm-resize',
        'textarea[data-editor-active-text-format]',
        context,
      ).forEach((textarea) => observer.observe(textarea.parentElement));
    },
  };
})(Drupal, once);
