<?php
//This file belongs to the BookFind project.
//Copyright (C) 2026 Chromared
//
//This program is free software: you can redistribute it and/or modify
//it under the terms of the GNU Affero General Public License as
//published by the Free Software Foundation, either version 3 of the
//License, or (at your option) any later version.
//
//This program is distributed in the hope that it will be useful,
//but WITHOUT ANY WARRANTY; without even the implied warranty of
//MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
//GNU Affero General Public License for more details.
//
//You should have received a copy of the GNU Affero General Public License
//along with this program.  If not, see <https://www.gnu.org/licenses/>.
?>
<?php require_once __DIR__ . '/includes/paths.php';
require_once ROOT_PATH . '/actions/functions/sessionInit.php'; ?>

<?php require_once ROOT_PATH . '/actions/functions/sessionInit.php';
require_once ROOT_PATH . '/actions/functions/homepageFunction.php';

$homepagePreview = $_SERVER['REQUEST_METHOD'] === 'POST'
    && isset($_POST['previewHomepage'])
    && in_array((string)($_SESSION['grade'] ?? ''), ['1', '2'], true);
$homepagePreviewError = null;
if ($homepagePreview) {
    require_once ROOT_PATH . '/actions/functions/csrfFunction.php';
    csrf_verify();
}

// Landing page content falls back to BookFind's default when the database is unavailable.
$landingStats = ['books' => 0, 'available' => 0, 'loans' => 0, 'readers' => 0, 'popular' => []];
$homepage = bookfind_homepage_default();
try {
    require ROOT_PATH . '/actions/database.php';

    if ($db instanceof PDO) {
        $landingStats['books'] = (int)$db->query('SELECT COUNT(*) FROM books')->fetchColumn();
        $landingStats['available'] = (int)$db->query('SELECT COUNT(*) FROM books WHERE status = 0')->fetchColumn();
        $landingStats['loans'] = (int)$db->query('SELECT COUNT(*) FROM loans WHERE status = 1')->fetchColumn();
        $landingStats['readers'] = (int)$db->query('SELECT COUNT(DISTINCT borrower_id) FROM loans')->fetchColumn();
        $landingStats['popular'] = $db->query(
            'SELECT b.id, b.title, b.author, b.type, b.genre, b.series, b.volume, b.status, COUNT(l.id) AS nb_loans
             FROM books b
             LEFT JOIN loans l ON l.book_id = b.id
             GROUP BY b.id, b.title, b.author, b.type, b.genre, b.series, b.volume, b.status
             ORDER BY nb_loans DESC, b.title
             LIMIT 4'
        )->fetchAll(PDO::FETCH_ASSOC);
        $homepage = bookfind_homepage_load($db);
    }
} catch (PDOException $exception) {
    error_log('BookFind could not load homepage data: ' . $exception->getMessage());
    $landingStats = ['books' => 0, 'available' => 0, 'loans' => 0, 'readers' => 0, 'popular' => []];
}

if ($homepagePreview) {
    try {
        $homepage = bookfind_homepage_preview($homepage, $_POST, $_FILES, $db instanceof PDO ? $db : null);
    } catch (InvalidArgumentException $exception) {
        $homepagePreviewError = $exception->getMessage();
    } catch (Throwable $exception) {
        error_log('BookFind could not render homepage preview: ' . $exception->getMessage());
        $homepagePreviewError = bookfind_translate('The homepage preview could not be generated.');
    }
}

function renderHomepageBookCard(array $book): void
{
    ?>
    <article class="book-card">
      <div class="book-card__cover">
        <?php if ($book['status'] == 1) { ?>
          <span class="book-card__status"><span class="badge badge--warning"><?= bookfind_translate('Borrowed'); ?></span></span>
        <?php } ?>
        <svg class="icon"><use href="#i-book"/></svg>
      </div>
      <div class="book-card__body">
        <div class="book-card__title"><?= htmlspecialchars($book['title'], ENT_QUOTES, 'UTF-8'); ?></div>
        <div class="book-card__author"><?= htmlspecialchars($book['author'], ENT_QUOTES, 'UTF-8'); ?></div>
        <div class="book-card__meta">
          <?php if (!empty($book['type'])) { ?><span class="chip"><?= htmlspecialchars($book['type'], ENT_QUOTES, 'UTF-8'); ?></span><?php } ?>
          <?php if (!empty($book['genre'])) { ?><span class="chip"><?= htmlspecialchars($book['genre'], ENT_QUOTES, 'UTF-8'); ?></span><?php } ?>
          <?php if (!empty($book['series'])) { ?><span class="chip"><?= bookfind_translate('Volume'); ?> <?= htmlspecialchars((string)$book['volume'], ENT_QUOTES, 'UTF-8'); ?></span><?php } ?>
        </div>
        <div class="book-card__foot">
          <a href="<?= url('books-reader.php?id=' . (int)$book['id']); ?>" class="btn btn--secondary"><?= bookfind_translate('View'); ?></a>
        </div>
      </div>
    </article>
    <?php
}

$schoolName = trim((string)($homepage['settings']['school_name'] ?? ''));
$schoolLogoUrl = $homepage['settings']['school_logo_preview']
    ?? bookfind_homepage_image_url($homepage['settings']['school_logo'] ?? null);
$homepageElements = $homepage['sections'];
foreach ($homepage['categories'] as $category) {
    $visibleItems = array_values(array_filter($category['items'], static function ($item) {
        return !empty($item['enabled']);
    }));
    if (empty($category['enabled']) || $visibleItems === []) {
        continue;
    }

    $category['section_type'] = 'category';
    $category['items'] = $visibleItems;
    $homepageElements[] = $category;
}
usort($homepageElements, static function ($left, $right) {
    return [(int)$left['position'], (int)($left['id'] ?? 0)]
        <=> [(int)$right['position'], (int)($right['id'] ?? 0)];
});
?>
<!DOCTYPE html>
<html lang="<?= $GLOBALS['bookfindLocale'] === 'fr_FR' ? 'fr' : 'en'; ?>" data-theme="<?php include ROOT_PATH . '/actions/users/decodeThemeAction.php'; ?>">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= htmlspecialchars($schoolName !== '' ? $schoolName . ' — BookFind' : bookfind_translate('BookFind — Library of the C.D.I.'), ENT_QUOTES, 'UTF-8'); ?></title>
  <?php include ROOT_PATH . '/includes/header.php'; ?>
</head>

<body>
  <noscript><style>.reveal { opacity: 1; transform: none; }</style></noscript>
  <?php include ROOT_PATH . '/includes/navbar.php'; ?>
  <main class="page">
    <div class="container">
      <?php if ($homepagePreview) { ?>
        <div class="alert alert--warning" role="status">
          <strong><?= bookfind_translate('Homepage preview'); ?></strong>
          <?= bookfind_translate('Changes shown here have not been saved.'); ?>
          <a href="<?= url('gestion/homepage.php'); ?>"><?= bookfind_translate('Return to homepage customization'); ?></a>
          <?php if ($homepagePreviewError !== null) { ?>
            <div role="alert"><?= htmlspecialchars($homepagePreviewError, ENT_QUOTES, 'UTF-8'); ?></div>
          <?php } ?>
        </div>
      <?php } ?>
      <section class="hero">
        <div class="hero__content">
          <?php if ($schoolLogoUrl !== null) { ?>
            <img class="hero__school-logo" src="<?= htmlspecialchars($schoolLogoUrl, ENT_QUOTES, 'UTF-8'); ?>" alt="<?= htmlspecialchars($schoolName !== '' ? $schoolName : bookfind_translate('School logo'), ENT_QUOTES, 'UTF-8'); ?>">
          <?php } ?>
          <?php if ($schoolName !== '') { ?>
            <h1 class="hero__title"><?= htmlspecialchars($schoolName, ENT_QUOTES, 'UTF-8'); ?></h1>
          <?php } else { ?>
            <h1 class="hero__title"><?= bookfind_translate('All the C.D.I. books'); ?><br><span class="hero__accent"><?= bookfind_translate('just'); ?></span> <?= bookfind_translate('a click away'); ?></h1>
          <?php } ?>
          <p class="hero__subtitle"><?= bookfind_translate("Your school's digital library portal"); ?></p>
        </div>
      </section>

      <?php foreach ($homepageElements as $section) {
        if (empty($section['enabled'])) {
          continue;
        }

        switch ($section['section_type']) {
          case 'stats': ?>
            <section class="landing-stats reveal" aria-label="<?= bookfind_translate('Library statistics'); ?>">
              <div class="landing-stat reveal">
                <span class="landing-stat__icon"><svg class="icon"><use href="#i-book"/></svg></span>
                <span class="landing-stat__value"><?= number_format($landingStats['books']); ?></span>
                <span class="landing-stat__label"><?= bookfind_translate('Books in the catalog'); ?></span>
              </div>
              <div class="landing-stat reveal">
                <span class="landing-stat__icon"><svg class="icon"><use href="#i-check"/></svg></span>
                <span class="landing-stat__value"><?= number_format($landingStats['available']); ?></span>
                <span class="landing-stat__label"><?= bookfind_translate('Available right now'); ?></span>
              </div>
              <div class="landing-stat reveal">
                <span class="landing-stat__icon"><svg class="icon"><use href="#i-arrow-up"/></svg></span>
                <span class="landing-stat__value"><?= number_format($landingStats['loans']); ?></span>
                <span class="landing-stat__label"><?= bookfind_translate($landingStats['loans'] === 1 ? 'Ongoing loan' : 'Ongoing loans'); ?></span>
              </div>
              <div class="landing-stat reveal">
                <span class="landing-stat__icon"><svg class="icon"><use href="#i-people"/></svg></span>
                <span class="landing-stat__value"><?= number_format($landingStats['readers']); ?></span>
                <span class="landing-stat__label"><?= bookfind_translate('Active readers'); ?></span>
              </div>
            </section>
          <?php break;
          case 'popular':
            if (!empty($landingStats['popular'])) { ?>
              <section class="featured reveal" aria-label="<?= bookfind_translate('Featured books'); ?>">
                <div class="section-head">
                  <h2><?= bookfind_translate('Featured books'); ?></h2>
                  <p><?= bookfind_translate('Most borrowed books in the C.D.I. right now.'); ?></p>
                </div>
                <div class="books-grid">
                  <?php foreach ($landingStats['popular'] as $book) { ?>
                    <article class="book-card">
                      <div class="book-card__cover">
                        <?php if ($book['status'] == 1) { ?>
                          <span class="book-card__status"><span class="badge badge--warning"><?= bookfind_translate('Borrowed'); ?></span></span>
                        <?php } ?>
                        <svg class="icon"><use href="#i-book"/></svg>
                      </div>
                      <div class="book-card__body">
                        <div class="book-card__title"><?= htmlspecialchars($book['title'], ENT_QUOTES, 'UTF-8'); ?></div>
                        <div class="book-card__author"><?= htmlspecialchars($book['author'], ENT_QUOTES, 'UTF-8'); ?></div>
                        <div class="book-card__meta">
                          <?php if (!empty($book['type'])) { ?><span class="chip"><?= htmlspecialchars($book['type'], ENT_QUOTES, 'UTF-8'); ?></span><?php } ?>
                          <?php if (!empty($book['genre'])) { ?><span class="chip"><?= htmlspecialchars($book['genre'], ENT_QUOTES, 'UTF-8'); ?></span><?php } ?>
                          <?php if (!empty($book['series'])) { ?><span class="chip"><?= bookfind_translate('Volume'); ?> <?= htmlspecialchars((string)$book['volume'], ENT_QUOTES, 'UTF-8'); ?></span><?php } ?>
                        </div>
                        <div class="book-card__foot">
                          <a href="<?= url('books-reader.php?id=' . (int)$book['id']); ?>" class="btn btn--secondary"><?= bookfind_translate('View'); ?></a>
                        </div>
                      </div>
                    </article>
                  <?php } ?>
                </div>
              </section>
            <?php }
            break;
          case 'steps': ?>
            <section class="steps reveal">
              <div class="section-head">
                <h2><?= bookfind_translate('How does it work?'); ?></h2>
                <p><?= bookfind_translate('Three steps to get the most out of the library.'); ?></p>
              </div>
              <div class="grid grid--3">
                <div class="step reveal">
                  <div class="step__head">
                    <span class="step__icon"><svg class="icon"><use href="#i-search"/></svg></span>
                    <span class="step__num">1</span>
                  </div>
                  <h3><?= bookfind_translate('Search'); ?></h3>
                  <p><?= bookfind_translate("Find the book you're looking for across the entire C.D.I. catalog."); ?></p>
                </div>
                <div class="step reveal">
                  <div class="step__head">
                    <span class="step__icon"><svg class="icon"><use href="#i-book"/></svg></span>
                    <span class="step__num">2</span>
                  </div>
                  <h3><?= bookfind_translate('Borrow'); ?></h3>
                  <p><?= bookfind_translate('A manager records your loan in a few seconds.'); ?></p>
                </div>
                <div class="step reveal">
                  <div class="step__head">
                    <span class="step__icon"><svg class="icon"><use href="#i-arrow-up"/></svg></span>
                    <span class="step__num">3</span>
                  </div>
                  <h3><?= bookfind_translate('Track'); ?></h3>
                  <p><?= bookfind_translate('Find your due dates and returns from your profile.'); ?></p>
                </div>
              </div>
            </section>
          <?php break;
          case 'cta':
            if (!isset($_SESSION['auth'])) { ?>
              <section class="cta reveal">
                <div class="cta__inner">
                  <h2><?= bookfind_translate('Ready to explore the catalog?'); ?></h2>
                  <p><?= bookfind_translate('Create an account to borrow and track your books.'); ?></p>
                  <div class="btn-group">
                    <a href="<?= url('signup.php'); ?>" class="btn btn--primary btn--lg"><?= bookfind_translate('Sign up'); ?></a>
                    <a href="<?= url('login.php'); ?>" class="btn btn--secondary btn--lg"><?= bookfind_translate('Sign in'); ?></a>
                  </div>
                </div>
              </section>
            <?php }
            break;
          case 'custom':
            $customTitle = (string)($section['title'] ?? '');
            $customImageUrl = $section['preview_image_url'] ?? bookfind_homepage_image_url($section['image_path'] ?? null);
            $customBody = (string)($section['body'] ?? '');
            $customLinkLabel = (string)($section['link_label'] ?? '');
            $customLinkUrl = (string)($section['link_url'] ?? '');
            ?>
            <section class="homepage-custom reveal">
              <div class="homepage-custom__content">
                <h2><?= htmlspecialchars($customTitle, ENT_QUOTES, 'UTF-8'); ?></h2>
                <?php if ($customBody !== '') { ?>
                  <div class="homepage-custom__text"><?= nl2br(htmlspecialchars($customBody, ENT_QUOTES, 'UTF-8'), false); ?></div>
                <?php } ?>
                <?php if ($customLinkLabel !== '' && $customLinkUrl !== '') { ?>
                  <a class="btn btn--primary mt-3" href="<?= htmlspecialchars(bookfind_homepage_link_href($customLinkUrl), ENT_QUOTES, 'UTF-8'); ?>"><?= htmlspecialchars($customLinkLabel, ENT_QUOTES, 'UTF-8'); ?></a>
                <?php } ?>
              </div>
              <?php if ($customImageUrl !== null) { ?>
                <button class="homepage-custom__image-trigger" type="button" data-modal-open="homepageImageModal" data-image-src="<?= htmlspecialchars($customImageUrl, ENT_QUOTES, 'UTF-8'); ?>" data-image-alt="<?= htmlspecialchars($customTitle, ENT_QUOTES, 'UTF-8'); ?>" aria-label="<?= htmlspecialchars(bookfind_translate('Enlarge image') . ': ' . $customTitle, ENT_QUOTES, 'UTF-8'); ?>">
                  <img class="homepage-custom__image" src="<?= htmlspecialchars($customImageUrl, ENT_QUOTES, 'UTF-8'); ?>" alt="<?= htmlspecialchars($customTitle, ENT_QUOTES, 'UTF-8'); ?>">
                </button>
              <?php } ?>
            </section>
            <?php break;
          case 'category': ?>
            <?php $categoryTitleId = (string)($section['id'] ?? $section['category_key'] ?? 'preview'); ?>
            <section class="homepage-category reveal" aria-labelledby="homepage-category-title-<?= htmlspecialchars($categoryTitleId, ENT_QUOTES, 'UTF-8'); ?>">
              <header class="homepage-category__head">
                <h2 id="homepage-category-title-<?= htmlspecialchars($categoryTitleId, ENT_QUOTES, 'UTF-8'); ?>"><?= htmlspecialchars($section['title'], ENT_QUOTES, 'UTF-8'); ?></h2>
              </header>
              <div class="homepage-category__items">
                <?php foreach ($section['items'] as $item) {
                  if ($item['section_type'] === 'custom') {
                    $customImageUrl = $item['preview_image_url'] ?? bookfind_homepage_image_url($item['image_path'] ?? null);
                    $customBody = (string)($item['body'] ?? '');
                    $customLinkLabel = (string)($item['link_label'] ?? '');
                    $customLinkUrl = (string)($item['link_url'] ?? ''); ?>
                    <article class="homepage-custom">
                      <div class="homepage-custom__content">
                        <h3><?= htmlspecialchars($item['title'], ENT_QUOTES, 'UTF-8'); ?></h3>
                        <?php if ($customBody !== '') { ?>
                          <div class="homepage-custom__text"><?= nl2br(htmlspecialchars($customBody, ENT_QUOTES, 'UTF-8'), false); ?></div>
                        <?php } ?>
                        <?php if ($customLinkLabel !== '' && $customLinkUrl !== '') { ?>
                          <a class="btn btn--primary mt-3" href="<?= htmlspecialchars(bookfind_homepage_link_href($customLinkUrl), ENT_QUOTES, 'UTF-8'); ?>"><?= htmlspecialchars($customLinkLabel, ENT_QUOTES, 'UTF-8'); ?></a>
                        <?php } ?>
                      </div>
                      <?php if ($customImageUrl !== null) { ?>
                        <button class="homepage-custom__image-trigger" type="button" data-modal-open="homepageImageModal" data-image-src="<?= htmlspecialchars($customImageUrl, ENT_QUOTES, 'UTF-8'); ?>" data-image-alt="<?= htmlspecialchars($item['title'], ENT_QUOTES, 'UTF-8'); ?>" aria-label="<?= htmlspecialchars(bookfind_translate('Enlarge image') . ': ' . $item['title'], ENT_QUOTES, 'UTF-8'); ?>">
                          <img class="homepage-custom__image" src="<?= htmlspecialchars($customImageUrl, ENT_QUOTES, 'UTF-8'); ?>" alt="<?= htmlspecialchars($item['title'], ENT_QUOTES, 'UTF-8'); ?>">
                        </button>
                      <?php } ?>
                    </article>
                  <?php } elseif ($item['section_type'] === 'playlist') { ?>
                    <article class="homepage-playlist">
                      <div class="section-head">
                        <h3><?= htmlspecialchars($item['title'], ENT_QUOTES, 'UTF-8'); ?></h3>
                        <?php if (!empty($item['body'])) { ?>
                          <p><?= nl2br(htmlspecialchars($item['body'], ENT_QUOTES, 'UTF-8'), false); ?></p>
                        <?php } ?>
                      </div>
                      <?php if ($item['books'] !== []) { ?>
                        <div class="books-grid">
                          <?php foreach ($item['books'] as $book) {
                            renderHomepageBookCard($book);
                          } ?>
                        </div>
                      <?php } ?>
                    </article>
                  <?php }
                } ?>
              </div>
            </section>
            <?php break;
        }
      } ?>
    </div>
  </main>

  <div class="modal homepage-image-modal" id="homepageImageModal">
    <div class="modal__backdrop">
      <div class="modal__dialog homepage-image-modal__dialog" role="dialog" aria-modal="true" aria-label="<?= htmlspecialchars(bookfind_translate('Image preview'), ENT_QUOTES, 'UTF-8'); ?>">
        <button type="button" class="modal__close homepage-image-modal__close" data-modal-close data-autofocus aria-label="<?= htmlspecialchars(bookfind_translate('Close'), ENT_QUOTES, 'UTF-8'); ?>">
          <svg class="icon"><use href="#i-x"/></svg>
        </button>
        <img class="homepage-image-modal__image" data-modal-image src="" alt="">
      </div>
    </div>
  </div>

  <?php if (isset($_GET['signup']) and isset($_SESSION['auth'])) { ?>
    <div class="modal" id="successModal">
      <div class="modal__backdrop">
        <div class="modal__dialog" role="dialog" aria-modal="true" aria-labelledby="successModalLabel">
          <div class="modal__header">
            <h2 class="modal__title" id="successModalLabel"><?= bookfind_translate('Signup successful'); ?></h2>
            <button type="button" class="modal__close" data-modal-close aria-label="<?= bookfind_translate('Close'); ?>">
              <svg class="icon"><use href="#i-x"/></svg>
            </button>
          </div>
          <div class="modal__body">
            <?= bookfind_translate('Your account has been created successfully. To sign in, you will need your username, which is the following:'); ?> <strong><?= htmlspecialchars($_SESSION['username']); ?></strong>.
          </div>
          <div class="modal__footer">
            <button type="button" class="btn btn--success" data-modal-close><?= bookfind_translate('OK'); ?></button>
          </div>
        </div>
      </div>
    </div>
    <script nonce="<?= htmlspecialchars($_SESSION['csp_nonce'] ?? '') ?>">
      document.addEventListener("DOMContentLoaded", function() {
        var modal = document.getElementById('successModal');
        modal.classList.add('is-open');
        document.body.classList.add('modal-open');
      });
    </script>
  <?php } ?>
  <script nonce="<?= htmlspecialchars($_SESSION['csp_nonce'] ?? '') ?>">
    // Scroll reveal — sections fade up gently as they enter the viewport
    document.addEventListener("DOMContentLoaded", function() {
      var els = document.querySelectorAll('.reveal');
      if (!('IntersectionObserver' in window)) {
        for (var i = 0; i < els.length; i++) { els[i].classList.add('is-visible'); }
        return;
      }
      var io = new IntersectionObserver(function(entries) {
        for (var i = 0; i < entries.length; i++) {
          if (entries[i].isIntersecting) {
            entries[i].target.classList.add('is-visible');
            io.unobserve(entries[i].target);
          }
        }
      }, { threshold: 0.12 });
      for (var j = 0; j < els.length; j++) { io.observe(els[j]); }
    });
  </script>
  <?php include ROOT_PATH . '/includes/footer.php'; ?>
</body>

</html>
