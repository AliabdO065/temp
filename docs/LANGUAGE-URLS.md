# Language-independent addresses

Public, student and admin pages now use `/`, `/courses`, `/account`, `/admin` etc. There is no language prefix or `?lang=` parameter in normal navigation. Switching language sends a CSRF-protected POST to `/language/{locale}`, then redirects back to the same internal page/query. External and protocol-relative return URLs are rejected. Locale is validated against French/Arabic/English/Spanish, remembered in the server session and an encrypted HttpOnly preference cookie, and saved to the authenticated user's preference.

Old GET bookmarks such as `/ar/courses` redirect to `/courses`, selecting that session's language. Old POST addresses are not redirected. Verification and PayPal URLs are newly generated against clean routes; previous language-prefixed signed links should be reissued rather than rewriting their signatures.

All localized HTML has `Content-Language`, correct `lang`/`dir`, `Vary: Cookie` and private/no-store cache headers, so one visitor's language is not cached for another. Sitemap lists each clean URL once. Canonical URLs have no locale. Hreflang alternatives were removed because there are no independently addressable language versions. This is a UX choice: independent indexing of each translation would require language-specific URLs/domains later.

The studio redesign replaces the long homepage card sequence with a typographic introduction, study photograph, four skill links, concise course rows, instructor section, three learning steps, pricing link and FAQ. Prices and content are still edited in the same CMS; payment/stage/access protections remain in place.

Admin presentation language is separate: /admin/language/ar or /admin/language/en stores admin_locale, leaving the public/student language unchanged. Public switch throttling is isolated from registration and login throttling.
