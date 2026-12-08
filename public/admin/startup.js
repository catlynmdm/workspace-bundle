// Adds "Product workspace" to the classic admin: a sidebar button and a menu entry.
document.addEventListener(catlyn.events.preMenuBuild, function (e) {
    const user = catlyn.globalmanager.get('user');
    if (!user.isAllowed('catlyn_workspace_access')) {
        return;
    }
    const open = function () { window.open('/admin/catlyn-workspace', '_blank'); };
    const menu = e.detail.menu;
    if (menu.extras) {
        menu.extras.items.push({
            text: t('catlyn_workspace'),
            iconCls: 'catlyn_workspace_nav_icon',
            priority: 1,
            itemId: 'catlyn_workspace_menu_workspace',
            handler: open
        });
    }
});

document.addEventListener(catlyn.events.catlynReady, function () {
    const user = catlyn.globalmanager.get('user');
    const nav = document.getElementById('catlyn_navigation');
    if (!user.isAllowed('catlyn_workspace_access') || !nav || document.getElementById('catlyn_workspace_nav_button')) {
        return;
    }
    const ul = nav.querySelector('ul');
    const li = document.createElement('li');
    li.id = 'catlyn_workspace_nav_button';
    li.setAttribute('data-menu-tooltip', t('catlyn_workspace'));
    li.className = 'catlyn_menu_item catlyn_workspace_nav_button';
    li.innerHTML = '<img src="/bundles/catlynadmin/img/flat-white-icons/catlyn-sign.svg" alt="">';
    li.addEventListener('click', function () { window.open('/admin/catlyn-workspace', '_blank'); });
    ul.insertBefore(li, ul.firstChild);
    if (catlyn.helpers.initMenuTooltips) {
        catlyn.helpers.initMenuTooltips();
    }
});
