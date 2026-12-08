<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#f6f5ef">
    <title>CU Shop — Your campus, your marketplace</title>
    @vite(['resources/css/app.css', 'resources/ts/app.ts'])
</head>
<body>
    <header class="site-header">
        <a class="brand" href="{{ route('home') }}" aria-label="CU Shop home">
            <span class="brand-mark">CU</span>
            <span>campus<span class="brand-light">shop</span></span>
        </a>
        <nav class="main-nav" aria-label="Main navigation">
            <a href="#shop">Shop</a>
            <a href="#why-campus">Why campus</a>
        </nav>
        <a class="cart-link" href="#shop" aria-label="Shopping bag">
            Bag <span class="cart-count" data-cart-count aria-live="polite">0</span>
        </a>
    </header>

    <main>
        <section class="hero" aria-labelledby="hero-title">
            <div class="hero-copy">
                <p class="eyebrow"><span class="status-dot"></span> Made for campus life</p>
                <h1 id="hero-title">Good finds.<br><span>Great campus.</span></h1>
                <p class="hero-description">The little things that make student life a little better, all in one place.</p>
                <a class="button button-dark" href="#shop">Explore the shop <span aria-hidden="true">↗</span></a>
                <div class="hero-note"><span aria-hidden="true">✳</span> Curated for your everyday</div>
            </div>
            <div class="hero-art" aria-label="Illustration of campus essentials" role="img">
                <div class="art-sun"></div>
                <div class="art-caption">THE CAMPUS<br>EDIT / NO. 01</div>
                <div class="art-book art-book-one"><span>MAKE<br>ROOM<br>TO GROW</span></div>
                <div class="art-book art-book-two"></div>
                <div class="art-cup"><span>CU</span></div>
                <div class="art-plant"><i></i><i></i><i></i><b></b></div>
                <span class="art-sparkle sparkle-one">✳</span>
                <span class="art-sparkle sparkle-two">✳</span>
            </div>
            <div class="hero-bottom">
                <span>YOUR CAMPUS, YOUR MARKETPLACE</span>
                <span>01 — 04 <span aria-hidden="true">↓</span></span>
            </div>
        </section>

        <section class="shop-section" id="shop" aria-labelledby="shop-title">
            <div class="section-heading">
                <div>
                    <p class="eyebrow">The good stuff</p>
                    <h2 id="shop-title">Campus essentials</h2>
                </div>
                <p>Everyday favorites for wherever<br>your day takes you.</p>
            </div>
            <div class="filter-row" role="group" aria-label="Filter products by category">
                <button class="filter-button is-active" type="button" data-filter="all" aria-pressed="true">Everything</button>
                <button class="filter-button" type="button" data-filter="study" aria-pressed="false">Study</button>
                <button class="filter-button" type="button" data-filter="wear" aria-pressed="false">Wear</button>
                <button class="filter-button" type="button" data-filter="daily" aria-pressed="false">Daily</button>
            </div>

            <div class="product-grid">
                <article class="product-card" data-category="study" data-name="The daily notebook">
                    <div class="product-art product-art-notebook"><span>little<br>by little.</span><small>CU / NOTES</small></div>
                    <div class="product-info"><div><p class="product-category">Study · Paper goods</p><h3>The daily notebook</h3></div><span class="product-price">$12</span></div>
                    <button class="add-button" type="button" data-add-to-cart aria-label="Add The daily notebook to bag">Add to bag <span aria-hidden="true">+</span></button>
                </article>
                <article class="product-card" data-category="wear" data-name="Campus crewneck">
                    <div class="product-art product-art-crew"><div class="crewneck"><span>campus<br>club</span></div><span class="art-tag">WEEKEND UNIFORM</span></div>
                    <div class="product-info"><div><p class="product-category">Wear · Soft goods</p><h3>Campus crewneck</h3></div><span class="product-price">$38</span></div>
                    <button class="add-button" type="button" data-add-to-cart aria-label="Add Campus crewneck to bag">Add to bag <span aria-hidden="true">+</span></button>
                </article>
                <article class="product-card" data-category="daily" data-name="Morning mug">
                    <div class="product-art product-art-mug"><div class="mug"><span>one more<br>chapter</span></div><span class="mug-sun">☼</span></div>
                    <div class="product-info"><div><p class="product-category">Daily · Drinkware</p><h3>Morning mug</h3></div><span class="product-price">$18</span></div>
                    <button class="add-button" type="button" data-add-to-cart aria-label="Add Morning mug to bag">Add to bag <span aria-hidden="true">+</span></button>
                </article>
                <article class="product-card" data-category="study" data-name="Study session kit">
                    <div class="product-art product-art-kit"><div class="pencil"></div><div class="kit-card">A LITTLE<br>FOCUS GOES<br>A LONG WAY.</div><span class="kit-star">✳</span></div>
                    <div class="product-info"><div><p class="product-category">Study · Desk essentials</p><h3>Study session kit</h3></div><span class="product-price">$24</span></div>
                    <button class="add-button" type="button" data-add-to-cart aria-label="Add Study session kit to bag">Add to bag <span aria-hidden="true">+</span></button>
                </article>
            </div>
            <p class="empty-state" data-empty-state hidden>No finds in this category just yet. Try another one.</p>
        </section>

        <section class="campus-note" id="why-campus">
            <p class="eyebrow">A little closer to home</p>
            <h2>Good things happen<br><span>when we shop local.</span></h2>
            <p>Made for students, inspired by campus, and ready to go wherever the semester takes you.</p>
            <a href="#shop" class="text-link">Find your next favorite <span aria-hidden="true">↗</span></a>
            <div class="note-stamp" aria-hidden="true">GOOD<br>THINGS<br>GROW<br>HERE</div>
        </section>
    </main>

    <footer class="site-footer">
        <a class="brand" href="{{ route('home') }}"><span class="brand-mark">CU</span><span>campus<span class="brand-light">shop</span></span></a>
        <p>Made for campus life. © {{ date('Y') }} CU Shop</p>
        <a href="#hero-title">Back to top ↑</a>
    </footer>
</body>
</html>
