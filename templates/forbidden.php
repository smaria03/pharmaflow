<?php
/** HTTP 403: signed in, but this page belongs to another role (M9, SPEC section 4). */
?>
<section class="card">
    <h1>You don't have access to this page</h1>
    <p>This page belongs to another role. Use the menu above to find your screens.</p>
    <p><a class="link-standalone" href="<?= e(url('/')) ?>">Go to my start page</a></p>
</section>
