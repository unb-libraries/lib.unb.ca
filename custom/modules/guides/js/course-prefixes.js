(function (Drupal, once) {
  Drupal.behaviors.coursePrefixesFilter = {
    attach: function (context) {
      once('course-prefixes-filter', 'input.course-prefixes-filter', context).forEach(function (input) {
        input.addEventListener('input', function () {
          var query = input.value.trim().toLowerCase();
          document.querySelectorAll('.course-prefixes-filterable tbody tr, ul.course-prefixes-filterable > li').forEach(function (row) {
            row.hidden = query !== '' && !row.textContent.toLowerCase().includes(query);
          });
        });
      });
    }
  };
})(Drupal, once);
