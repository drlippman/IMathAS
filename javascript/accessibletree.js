class AccessibleTreeWidget {
    constructor(container, data, options = {}) {
        this.container = container;
        this.data = data;
        this.options = {
            selectionMode: options.selectionMode || 'single', // 'single' or 'multi'
            selectableItems: options.selectableItems || 'all', // 'all', 'children', 'parents'
            showCounts: options.showCounts || false,
            onSelectionChange: options.onSelectionChange || (() => {}),
            onLoadError: options.onLoadError || ((error, item) => console.error('Failed to load children for', item.label, error)),
            autoFocus: options.autoFocus || false, // move DOM focus into the tree on init
            ...options
        };

        AccessibleTreeWidget.instanceCount = (AccessibleTreeWidget.instanceCount || 0) + 1;
        this.idPrefix = 'atw' + AccessibleTreeWidget.instanceCount;

        this.selectedItems = new Set();
        this.expandedItems = new Set();
        this.renderedItems = new Map();
        this.focusedItem = null;
        this.loadingItems = new Set(); // Track items currently being loaded
        this.loadedItems = new Set(); // Track items that have been loaded
        
        this.init();
    }

    init() {
        this.container.innerHTML = '';
        this.container.className = 'tree-widget';
        
        this.initializeSelection(this.data);
        if (this.options.showCounts) {
            this.initializeCounts(this.data);
        }

        const tree = document.createElement('ul');
        tree.className = 'tree-list';
        tree.setAttribute('role', 'tree');
        tree.setAttribute('aria-label', 'Tree navigation');
        tree.setAttribute('aria-multiselectable', this.options.selectionMode === 'multi');
        
        this.renderItems(this.data, tree, 1);
        this.container.appendChild(tree);
        
        this.bindEvents();
        this.setInitialFocus();
        this.updateSelectionUI(); // Ensure initial ARIA states are correct
    }

    renderItems(items, parentElement, level) {
        items.forEach(item => {
            const li = this.createTreeItem(item, level);
            parentElement.appendChild(li);
            this.renderedItems.set(item.id, { element: li, data: item });
        });
    }

    createTreeItem(item, level) {
        const li = document.createElement('li');
        li.className = 'tree-item';
        li.setAttribute('role', 'treeitem');
        li.setAttribute('aria-level', level);
        li.setAttribute('data-id', item.id);
        li.tabIndex = -1; // roving tabindex lives on the treeitem itself
        const labelId = this.idPrefix + '-lbl-' + item.id;
        li.setAttribute('aria-labelledby', labelId);

        const hasChildren = item.children && item.children.length > 0;
        const hasChildrenUrl = item.childrenUrl && !this.loadedItems.has(item.id);
        const canHaveChildren = hasChildren || hasChildrenUrl;
        const isExpanded = this.expandedItems.has(item.id);
        const isSelected = this.selectedItems.has(item.id);
        const isLoading = this.loadingItems.has(item.id);
        
        // Leaf items must not have aria-expanded, or they're announced as "collapsed"
        if (canHaveChildren) {
            li.setAttribute('aria-expanded', isExpanded);
        }
        if (isLoading) {
            li.setAttribute('aria-busy', 'true');
        }

        // Set selection attributes based on whether item can be selected
        if (this.canSelectItem(item)) {
            if (this.options.selectionMode === 'multi') {
                li.setAttribute('aria-checked', isSelected);
            } else {
                li.setAttribute('aria-selected', isSelected);
            }
        }

        const content = document.createElement('div');
        content.className = 'tree-item-content';

        if (item.disabled) content.classList.add('disabled');
        if (item.locked) content.classList.add('locked');
        if (isLoading) content.classList.add('loading');

        // Expander button
        const expander = document.createElement('button');
        expander.type = 'button';
        expander.className = 'tree-expander';
        expander.setAttribute('aria-hidden', 'true');
        expander.tabIndex = -1;
        
        if (canHaveChildren) {
            if (isLoading) {
                expander.textContent = '⟳';
                expander.style.animation = 'spin 1s linear infinite';
            } else {
                expander.textContent = isExpanded ? '-' : '+'; //'▼' : '▶';
                expander.style.animation = '';
            }
        } else {
            expander.classList.add('no-children');
        }

        // Selection input
        const selectionContainer = document.createElement('div');
        selectionContainer.className = 'tree-selection';
        
        if (this.canSelectItem(item)) {
            const input = document.createElement('input');
            input.type = this.options.selectionMode === 'single' ? 'radio' : 'checkbox';
            input.name = this.options.selectionMode === 'single' ? 'tree-selection' : '';
            input.value = item.id;
            input.tabIndex = -1;
            input.setAttribute('aria-hidden', 'true');
            input.disabled = item.disabled || item.locked;
            input.checked = isSelected;
            
            selectionContainer.appendChild(input);
        }

        // Optional icon (caller-provided trusted HTML, e.g. a type badge/img)
        let iconEl = null;
        if (item.icon && item.icon !== '') {
            iconEl = document.createElement('img');
            iconEl.className = 'tree-icon';
            iconEl.src = item.icon;
        }

        // Label
        const label = document.createElement('span');
        label.className = 'tree-label';
        label.id = labelId;
        if (item.hasOwnProperty('userights')) {
            label.classList.add('r' + item.userights);
        }
        label.textContent = item.label;
        if (this.options.showCounts && item.hasOwnProperty('count') && !item.childrenUrl && !item.notselectable) {
            const countdisp = document.createElement('span');
            countdisp.textContent = ' (' + item.count + ')';
            label.append(countdisp);
        }
        if (item.federated) {
            const fedicon = document.createElement('span');
            fedicon.className = "fedico";
            fedicon.title = _('Federated');
            fedicon.innerHTML = '&lrarr;';
            label.append(fedicon);
        }
        
        content.appendChild(expander);
        content.appendChild(selectionContainer);
        if (iconEl) {
            content.appendChild(iconEl);
        }
        content.appendChild(label);
        if (item.links || (canHaveChildren && this.options.selectionMode === 'multi')) {
            let linkspan = document.createElement("span");
            linkspan.className = "dropdown";

            let toggle = document.createElement("a");
            toggle.tabIndex = 0;
            toggle.className = "dropdown-toggle arrow-down";
            toggle.id = "tdd" + item.id;
            toggle.setAttribute("role", "button");
            toggle.setAttribute("data-toggle", "dropdown");
            toggle.setAttribute("aria-haspopup", "true");
            toggle.setAttribute("aria-expanded", "false");
            toggle.textContent = _('Actions');
            linkspan.appendChild(toggle);

            let menu = document.createElement("ul");
            menu.className = "dropdown-menu dropdown-menu-right";
            menu.setAttribute("role", "menu");
            menu.setAttribute("aria-labelledby", "tdd" + item.id);

            if (item.links) {
                for (let i=0;i<item.links.length;i++) {
                    let li = document.createElement("li");
                    let a = document.createElement("a");
                    a.href = item.links[i].href;
                    if (item.links[i].newtab) {
                        a.target = "_blank";
                    }
                    a.textContent = item.links[i].label;
                    li.appendChild(a);
                    menu.appendChild(li);
                }
            }
            if (canHaveChildren && this.options.selectionMode === 'multi') {
                let selAllLi = document.createElement("li");
                let selAllA = document.createElement("a");
                selAllA.href = "#";
                selAllA.className = "tree-action-select-all";
                selAllA.setAttribute("data-tree-action", "select-all");
                selAllA.setAttribute("data-item-id", item.id);
                selAllA.setAttribute("role", "menuitem");
                selAllA.textContent = _('Select all children');
                selAllLi.appendChild(selAllA);
                menu.appendChild(selAllLi);

                let unselAllLi = document.createElement("li");
                let unselAllA = document.createElement("a");
                unselAllA.href = "#";
                unselAllA.className = "tree-action-unselect-all";
                unselAllA.setAttribute("data-tree-action", "unselect-all");
                unselAllA.setAttribute("data-item-id", item.id);
                unselAllA.setAttribute("role", "menuitem");
                unselAllA.textContent = _('Un-Select all children');
                unselAllLi.appendChild(unselAllA);
                menu.appendChild(unselAllLi);
            }
            linkspan.appendChild(menu);
            content.appendChild(linkspan);
        }
        li.appendChild(content);

        // Children container (rendered only when expanded)
        if (canHaveChildren && isExpanded && hasChildren) {
            const childrenContainer = document.createElement('ul');
            childrenContainer.className = 'tree-children expanded';
            childrenContainer.setAttribute('role', 'group');
            
            this.renderItems(item.children, childrenContainer, level + 1);
            li.appendChild(childrenContainer);
        }

        return li;
    }

    initializeCounts(items) {
        let cnt = 0;
        items.forEach(item => {
            if (item.children && item.children.length > 0) {
                const childrencnt = this.initializeCounts(item.children);
                item.count = childrencnt;
                cnt += childrencnt;
            } else if (item.count) {
                cnt += item.count;
            }
        });
        return cnt;
    }

    initializeSelection(items, overrides) {
        overrides = overrides || [];
        let containsSelection = false;
        items.forEach(item => {
            // Add to selection if item is marked as selected and can be selected
            if ((item.selected || overrides.includes(item.id)) && this.canSelectItem(item)) {
                if (this.options.selectionMode === 'single') {
                    // For single select, clear previous selections
                    this.selectedItems.clear();
                    this.selectedItems.add(item.id);
                } else {
                    // For multi-select, add to selection
                    this.selectedItems.add(item.id);
                }
                containsSelection = true;
            }
            if (item.expanded) {
                this.expandedItems.add(item.id);
            }
            
            // Recursively process children if they exist
            if (item.children && item.children.length > 0) {
                const subContainsSelection = this.initializeSelection(item.children, overrides);
                if (subContainsSelection) {
                    this.expandedItems.add(item.id);
                    if (overrides.length) {
                        // when using overrides, need to rerender to force expansion
                        this.reRenderItem(item.id);
                    }
                }
                containsSelection = containsSelection || subContainsSelection;
            } 
        });
        return containsSelection;
    }

    canSelectItem(item) {
        if (item.notselectable) { return false;}

        const hasChildren = (item.children && item.children.length > 0) || (item.childrenUrl && !this.loadedItems.has(item.id));
        
        switch (this.options.selectableItems) {
            case 'children':
                return !hasChildren;
            case 'parents':
                return (hasChildren || item.count == 0);
            case 'all':
            default:
                return true;
        }
    }

    bindEvents() {
        this.container.addEventListener('click', this.handleClick.bind(this));
        this.container.addEventListener('keydown', this.handleKeydown.bind(this));
        // prevents focus going to inputs and buttons
        this.container.addEventListener('mousedown', (e)=>e.preventDefault());
    }

    handleClick(event) {
        const treeItem = event.target.closest('.tree-item');
        if (!treeItem) return;

        const actionElement = event.target.closest('[data-tree-action]');
        if (actionElement) {
            event.preventDefault();
            event.stopPropagation();
            const itemId = actionElement.getAttribute('data-item-id');
            const itemData = this.renderedItems.get(itemId)?.data;
            if (!itemData || itemData.disabled || itemData.locked) return;

            this.setFocus(treeItem);
            if (actionElement.getAttribute('data-tree-action') === 'select-all') {
                this.selectAllChildren(itemId);
            } else if (actionElement.getAttribute('data-tree-action') === 'unselect-all') {
                this.unselectAllChildren(itemId);
            }
            return;
        }

        if (event.target.closest('.dropdown')) {
            return;
        }

        const itemId = treeItem.getAttribute('data-id');
        const itemData = this.renderedItems.get(itemId)?.data;
        
        if (!itemData || itemData.disabled || itemData.locked) return;

        this.setFocus(treeItem);

        // Handle expander click
        if (event.target.classList.contains('tree-expander')) {
            this.toggleExpanded(itemId);
            return;
        }

        // Handle selection
        if (this.canSelectItem(itemData)) {
            this.toggleSelection(itemId);
        } else if ((itemData.children && itemData.children.length > 0) || (itemData.childrenUrl && !this.loadedItems.has(itemId))) {
            // If clicking on a non-selectable parent, toggle expansion
            this.toggleExpanded(itemId);
        }
    }

    handleKeydown(event) {
        const focusedElement = event.target.closest('.tree-item');
        if (!focusedElement) return;

        if (event.target.closest('.dropdown')) {
            // The Actions toggle is an <a role=button> with no href, so Enter
            // doesn't activate it natively, and the Bootstrap dropdown handler
            // doesn't handle Enter either.
            if (event.key === 'Enter' && event.target.classList.contains('dropdown-toggle')) {
                event.preventDefault();
                event.target.click();
            }
            return;
        }

        const itemId = focusedElement.getAttribute('data-id');
        const itemData = this.renderedItems.get(itemId)?.data;
        if (!itemData) return;
        // Like a click, disabled/locked items can't be expanded, collapsed, or
        // selected from the keyboard; navigation still works.
        const isInert = itemData.disabled || itemData.locked;
        const canHaveChildren = (itemData.children && itemData.children.length > 0) || (itemData.childrenUrl && !this.loadedItems.has(itemId));

        switch (event.key) {
            case 'ArrowDown':
                event.preventDefault();
                this.focusNext();
                break;
            case 'ArrowUp':
                event.preventDefault();
                this.focusPrevious();
                break;
            case 'ArrowRight':
                event.preventDefault();
                if (canHaveChildren && !this.loadingItems.has(itemId)) {
                    if (!this.expandedItems.has(itemId)) {
                        if (!isInert) {
                            this.toggleExpanded(itemId);
                        }
                    } else {
                        this.focusNext();
                    }
                }
                break;
            case 'ArrowLeft':
                event.preventDefault();
                if (this.expandedItems.has(itemId) && !isInert) {
                    this.toggleExpanded(itemId);
                } else {
                    this.focusParent(focusedElement);
                }
                break;
            case ' ':
            case 'Enter':
                event.preventDefault();
                if (isInert) {
                    break;
                }
                if (this.canSelectItem(itemData)) {
                    this.toggleSelection(itemId);
                } else if (canHaveChildren) {
                    this.toggleExpanded(itemId);
                }
                break;
            case 'Home':
                event.preventDefault();
                this.focusFirst();
                break;
            case 'End':
                event.preventDefault();
                this.focusLast();
                break;
        }
    }
    
    clearChildSelections(items) {
        items.forEach(item => {
            // Add to selection if item is marked as selected and can be selected
            if (this.selectedItems.has(item.id) && !item.locked) {
                this.selectedItems.delete(item.id);
            }
            // Recursively process children if they exist
            if (item.children && item.children.length > 0) {
                this.clearChildSelections(item.children);
            }
        });
    }

    toggleExpanded(itemId) {
        const item = this.renderedItems.get(itemId);
        if (!item) return;

        const hasChildren = item.data.children && item.data.children.length > 0;
        const hasChildrenUrl = item.data.childrenUrl && !this.loadedItems.has(itemId);
        const canHaveChildren = hasChildren || hasChildrenUrl;
        
        if (!canHaveChildren) return;

        const isExpanded = this.expandedItems.has(itemId);
        
        if (isExpanded) {
            // Collapse
            this.expandedItems.delete(itemId);
            if (hasChildren) {
                this.clearChildSelections(item.data.children);
            }
            this.options.onSelectionChange(this.getSelectedItems(), this.getSelectedNames());
            this.reRenderItem(itemId);
        } else {
            // Expand
            this.expandedItems.add(itemId);
            
            // If we need to load children, do so before expanding
            if (hasChildrenUrl) {
                this.loadChildren(itemId);
            } else {
                this.reRenderItem(itemId);
            }
        }
    }

    async loadChildren(itemId) {
        const item = this.renderedItems.get(itemId);
        if (!item || !item.data.childrenUrl || this.loadingItems.has(itemId) || this.loadedItems.has(itemId)) {
            return;
        }

        this.loadingItems.add(itemId);
        this.reRenderItem(itemId); // Show loading state

        try {
            const response = await fetch(item.data.childrenUrl);
            if (!response.ok) {
                throw new Error(`HTTP ${response.status}: ${response.statusText}`);
            }
            
            const children = await response.json();
            
            // Update the item data with loaded children
            item.data.children = Array.isArray(children) ? children : [];
            this.loadedItems.add(itemId);

            this.initializeSelection(item.data.children);
            
        } catch (error) {
            // Handle error - remove from expanded items and notify
            this.expandedItems.delete(itemId);
            this.options.onLoadError(error, item.data);
        } finally {
            this.loadingItems.delete(itemId);
            this.reRenderItem(itemId);
        }
    }

    reRenderItem(itemId) {
        const item = this.renderedItems.get(itemId);
        if (!item) return;

        // Re-render the item to show updated state
        const parentElement = item.element.parentNode;
        const level = parseInt(item.element.getAttribute('aria-level'));
        // If the focused item is this item or one of its descendants, it's
        // about to be removed from the DOM; remember it so the roving tabindex
        // (and DOM focus, if the user was in the tree) can be restored.
        const focusAffected = this.focusedItem && item.element.contains(this.focusedItem);
        const focusedId = focusAffected ? this.focusedItem.getAttribute('data-id') : null;
        const hadDomFocus = this.container.contains(document.activeElement);

        const newElement = this.createTreeItem(item.data, level);

        parentElement.replaceChild(newElement, item.element);
        this.renderedItems.set(itemId, { element: newElement, data: item.data });

        if (focusAffected) {
            // Prefer the same item in the new subtree; fall back to the
            // re-rendered item if the old focused descendant is no longer shown.
            let target = this.renderedItems.get(focusedId)?.element;
            if (!target || !newElement.contains(target)) {
                target = newElement;
            }
            this.setFocus(target, hadDomFocus);
        }
        this.updateSelectionUI();
    }

    toggleSelection(itemId) {
        const itemData = this.renderedItems.get(itemId)?.data;
        if (!itemData || !this.canSelectItem(itemData) || itemData.disabled || itemData.locked) return;

        if (this.options.selectionMode === 'single') {
            this.selectedItems.clear();
            this.selectedItems.add(itemId);
        } else {
            if (this.selectedItems.has(itemId)) {
                this.selectedItems.delete(itemId);
            } else {
                this.selectedItems.add(itemId);
            }
        }

        this.updateSelectionUI();
        this.options.onSelectionChange(this.getSelectedItems(), this.getSelectedNames());
    }

    async selectAllChildren(itemId) {
        const rootItem = this.renderedItems.get(itemId);
        if (!rootItem) return;

        const hasChildren = rootItem.data.children && rootItem.data.children.length > 0;
        const hasChildrenUrl = rootItem.data.childrenUrl && !this.loadedItems.has(itemId);
        if (!hasChildren && !hasChildrenUrl) return;

        this.expandedItems.add(itemId);
        await this.expandAllDescendants(rootItem.data);

        const updatedRoot = this.renderedItems.get(itemId)?.data;
        if (!updatedRoot) return;

        const descendantIds = this.collectSelectableDescendantIds(updatedRoot);
        descendantIds.forEach(id => this.selectedItems.add(id));

        this.reRenderItem(itemId);
        this.updateSelectionUI();
        this.options.onSelectionChange(this.getSelectedItems(), this.getSelectedNames());
    }

    unselectAllChildren(itemId) {
        const rootItem = this.renderedItems.get(itemId);
        if (!rootItem) return;

        if (!rootItem.data.children || rootItem.data.children.length === 0) return;

        const descendantIds = this.collectSelectableDescendantIds(rootItem.data);
        descendantIds.forEach(id => this.selectedItems.delete(id));

        this.reRenderItem(itemId);
        this.updateSelectionUI();
        this.options.onSelectionChange(this.getSelectedItems(), this.getSelectedNames());
    }

    async expandAllDescendants(item) {
        const itemId = item.id;
        const hasChildren = item.children && item.children.length > 0;
        const hasChildrenUrl = item.childrenUrl && !this.loadedItems.has(itemId);

        if (hasChildrenUrl) {
            await this.loadChildren(itemId);
            item = this.renderedItems.get(itemId)?.data || item;
        }

        if (!item.children || item.children.length === 0) {
            return;
        }

        this.expandedItems.add(itemId);
        this.reRenderItem(itemId);

        for (const child of item.children) {
            await this.expandAllDescendants(child);
        }
    }

    collectSelectableDescendantIds(item, ids = []) {
        if (!item.children || item.children.length === 0) {
            return ids;
        }

        item.children.forEach(child => {
            if (this.canSelectItem(child) && !child.disabled && !child.locked) {
                ids.push(child.id);
            }
            this.collectSelectableDescendantIds(child, ids);
        });

        return ids;
    }

    updateSelectionUI() {
        const inputs = this.container.querySelectorAll('input[type="radio"], input[type="checkbox"]');
        inputs.forEach(input => {
            input.checked = this.selectedItems.has(input.value);
        });

        // Update visual selection state and ARIA attributes
        const items = this.container.querySelectorAll('.tree-item');
        items.forEach(item => {
            const itemId = item.getAttribute('data-id');
            const isSelected = this.selectedItems.has(itemId);
            const content = item.querySelector('.tree-item-content');
            const itemData = this.renderedItems.get(itemId)?.data;
            
            if (this.canSelectItem(itemData)) {
                if (this.options.selectionMode === 'multi') {
                    item.setAttribute('aria-checked', isSelected);
                } else {
                    item.setAttribute('aria-selected', isSelected);
                }
            }
            
            if (isSelected) {
                content.classList.add('selected');
            } else {
                content.classList.remove('selected');
            }
        });
    }

    // Makes element the tree's single tab stop. moveDomFocus=false only
    // updates the roving tabindex without pulling focus from elsewhere on the page.
    setFocus(element, moveDomFocus = true) {
        if (!element) return;
        if (this.focusedItem) {
            this.focusedItem.tabIndex = -1;
        }

        this.focusedItem = element;
        element.tabIndex = 0;
        if (moveDomFocus) {
            element.focus();
        }
    }

    setInitialFocus() {
        const firstItem = this.container.querySelector('.tree-item');
        if (firstItem) {
            this.setFocus(firstItem, this.options.autoFocus);
        }
    }

    getVisibleItems() {
        return Array.from(this.container.querySelectorAll('.tree-item')).filter(item => {
            return item.offsetParent !== null;
        });
    }

    focusNext() {
        const visibleItems = this.getVisibleItems();
        const currentIndex = visibleItems.indexOf(this.focusedItem);
        const nextIndex = Math.min(currentIndex + 1, visibleItems.length - 1);
        this.setFocus(visibleItems[nextIndex]);
    }

    focusPrevious() {
        const visibleItems = this.getVisibleItems();
        const currentIndex = visibleItems.indexOf(this.focusedItem);
        const prevIndex = Math.max(currentIndex - 1, 0);
        this.setFocus(visibleItems[prevIndex]);
    }

    focusFirst() {
        const visibleItems = this.getVisibleItems();
        if (visibleItems.length > 0) {
            this.setFocus(visibleItems[0]);
        }
    }

    focusLast() {
        const visibleItems = this.getVisibleItems();
        if (visibleItems.length > 0) {
            this.setFocus(visibleItems[visibleItems.length - 1]);
        }
    }

    focusParent(element) {
        const level = parseInt(element.getAttribute('aria-level'));
        if (level <= 1) return;

        const visibleItems = this.getVisibleItems();
        const currentIndex = visibleItems.indexOf(element);
        
        for (let i = currentIndex - 1; i >= 0; i--) {
            const item = visibleItems[i];
            const itemLevel = parseInt(item.getAttribute('aria-level'));
            if (itemLevel < level) {
                this.setFocus(item);
                break;
            }
        }
    }

    getSelectedItems() {
        return Array.from(this.selectedItems);
    }
    getSelectedNames() {
        let names = [];
        this.selectedItems.forEach(item => {
            const itemData = this.renderedItems.get(item)?.data;
            names.push(itemData.label);
        });
        return names;
    }

    setSelectedItems(itemIds) {
        //this.selectedItems = new Set(itemIds);
        //this.updateSelectionUI();
        this.selectedItems.clear();
        this.initializeSelection(this.data, itemIds);
        this.updateSelectionUI();
    }

    unselectAll() {
        this.selectedItems.clear();
        this.updateSelectionUI();
    }
}