// Page switcher shared by the calculator and preference pages.
const pages = [['./', 'Puan hesaplama'], ['./tercih.html', 'Tercih robotu']]
export const pageTabs = active => `<nav class="page-tabs" aria-label="Sayfalar"><div>${pages.map(([href, label]) => `<a href="${href}"${href === active ? ' aria-current="page"' : ''}>${label}</a>`).join('')}</div></nav>`
