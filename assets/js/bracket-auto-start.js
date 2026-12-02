(() => {
    const bracketPage = document.querySelector('.bracket-page[data-category-name][data-bracket-source]');
    if (!bracketPage) {
        return;
    }

    const categoryName = bracketPage.dataset.categoryName;
    const source = bracketPage.dataset.bracketSource === 'group' ? 'Bagan Grup' : 'Bagan Knockout';
    const matchCards = Array.from(bracketPage.querySelectorAll('[data-match-id][data-match-status]'));
    if (matchCards.length === 0) {
        return;
    }

    const hasUnsavedChanges = () => Array.from(
        bracketPage.querySelectorAll('input:not([type="hidden"]), select, textarea')
    ).some((field) => field.value !== field.defaultValue);

    async function refreshScheduledMatches() {
        try {
            const response = await fetch('../index.php?live_scores=1', { cache: 'no-store' });
            if (!response.ok) {
                throw new Error('HTTP ' + response.status);
            }

            const payload = await response.json();
            if (!Array.isArray(payload.matches)) {
                throw new Error('Respons jadwal pertandingan tidak valid.');
            }

            const currentStatuses = new Map(
                payload.matches
                    .filter((match) => match.category === categoryName && match.source === source)
                    .map((match) => [String(match.id), match.state])
            );
            const matchStarted = matchCards.some((card) =>
                card.dataset.matchStatus !== 'Berlangsung'
                && currentStatuses.get(card.dataset.matchId) === 'live'
            );

            if (matchStarted && !hasUnsavedChanges()) {
                window.location.reload();
            }
        } catch (error) {
            console.error('Gagal memeriksa jadwal mulai pertandingan:', error);
        }
    }

    window.setInterval(refreshScheduledMatches, 15000);
})();
