<?php

namespace Drupal\lib_core\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Routing\TrustedRedirectResponse;
use Symfony\Component\HttpFoundation\Request;

/**
 * Redirects simple search forms to the Archivera (SydneyPLUS) portal.
 */
class ArchiveraSearchController extends ControllerBase {

  /**
   * The Archivera portal search page.
   */
  const PORTAL_URL = 'https://7067.sydneyplus.com/archive/final/Portal/Default.aspx';

  /**
   * Builds an Archivera basic search URL from the "q" parameter.
   *
   * Archivera takes the search as a quoted expression in the g_AACS parameter,
   * e.g. "final |Collection |AggBasic = 'orange'".
   */
  public function archiveraSearchHelper(Request $request) {
    $query = ['lang' => 'en-US'];

    // "|" separates g_AACS fields, so it can't appear in the term. Single
    // quotes delimit the term and are escaped by doubling them.
    $term = trim(str_replace('|', ' ', (string) $request->query->get('q', '')));
    if ($term !== '') {
      $term = str_replace("'", "''", $term);
      $query['g_AACS'] = "final |Collection |AggBasic = '{$term}'";
      $query['d'] = 'd';
    }

    $response = new TrustedRedirectResponse(self::PORTAL_URL . '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986));
    $response->getCacheableMetadata()->setCacheMaxAge(0);
    return $response;
  }

}
