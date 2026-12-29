/*
 * Catlyn Data Import – entry point in the classic admin (/admin).
 * Adds a "Data Import" menu and opens the import screen in a tab.
 */
catlyn.registerNS("catlyn.dataImport.panel");

catlyn.dataImport.panel = Class.create({
    tabId: "catlyn_data_import",

    initialize: function (templateId) {
        var tabPanel = Ext.getCmp("catlyn_panel_tabs");
        var existing = Ext.getCmp(this.tabId);
        var src = "/admin/catlyn/data-import?embed=1" + (templateId ? "&template=" + encodeURIComponent(templateId) : "");
        if (existing) {
            tabPanel.setActiveItem(existing);
            if (templateId) {
                var frame = existing.getEl().dom.querySelector("iframe");
                if (frame && frame.contentWindow && frame.contentWindow.catlynDataImportOpen) {
                    frame.contentWindow.catlynDataImportOpen(templateId);
                }
            }
            return;
        }

        this.panel = new Ext.Panel({
            id: this.tabId,
            title: "Data Import",
            iconCls: "catlyn_data_import_nav_icon",
            border: false,
            layout: "fit",
            closable: true,
            html: '<iframe src="' + src + '" title="Data Import" ' +
                'style="width:100%;height:100%;border:0;display:block;background:#f4f7fb"></iframe>'
        });

        tabPanel.add(this.panel);
        tabPanel.setActiveItem(this.panel);
        this.panel.on("destroy", function () {
            catlyn.globalmanager.remove("catlyn_data_import");
        });
        catlyn.layout.refresh();
    }
});

catlyn.dataImport.open = function (templateId) {
    var open = catlyn.globalmanager.get("catlyn_data_import");
    if (open && Ext.getCmp("catlyn_data_import")) {
        open.initialize(templateId);
    } else {
        catlyn.globalmanager.add("catlyn_data_import", new catlyn.dataImport.panel(templateId));
    }
};

document.addEventListener(catlyn.events.preMenuBuild, function (e) {
    var user = catlyn.globalmanager.get("user");
    var menu = e.detail.menu;
    if (!user || !(user.isAllowed("catlyn_data_import") || user.isAllowed("catlyn_data_import_run"))) {
        return;
    }

    menu.catlynDataImport = {
        label: "Data Import",
        iconCls: "catlyn_data_import_main_icon",
        priority: 25,
        shadow: false,
        cls: "catlyn_navigation_flyout",
        items: [{
            text: "Import templates",
            iconCls: "catlyn_data_import_nav_icon",
            itemId: "catlyn_menu_data_import_templates",
            handler: function () {
                catlyn.dataImport.open();
            }
        }]
    };
});
