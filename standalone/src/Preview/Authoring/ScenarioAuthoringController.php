<?php

declare(strict_types=1);

namespace Typo3Fractal\Preview\Authoring;

final readonly class ScenarioAuthoringController
{
    public function script(): string
    {
        return <<<'JAVASCRIPT'
            scenarioAuthoring = (() => {
                const scenarioTab = document.getElementById('scenarioInspectorTab');
                const contextTab = document.getElementById('contextInspectorTab');
                const scenarioPanel = document.getElementById('scenarioInspectorPanel');
                const contextPanel = document.getElementById('contextInspectorPanel');
                const capability = document.getElementById('scenarioCapability');
                const dirtyStatus = document.getElementById('scenarioDirtyStatus');
                const select = document.getElementById('scenarioSelect');
                const mutationToolbar = document.getElementById('scenarioMutationToolbar');
                const readonlyNotice = document.getElementById('scenarioReadonlyNotice');
                const createButton = document.getElementById('createScenarioButton');
                const renameButton = document.getElementById('renameScenarioButton');
                const resetButton = document.getElementById('resetScenarioButton');
                const saveButton = document.getElementById('saveScenarioButton');
                const createForm = document.getElementById('createScenarioForm');
                const createId = document.getElementById('createScenarioId');
                const createLabel = document.getElementById('createScenarioLabel');
                const renameForm = document.getElementById('renameScenarioForm');
                const renameLabel = document.getElementById('renameScenarioLabel');
                const validationSummary = document.getElementById('scenarioValidationSummary');
                const validationList = document.getElementById('scenarioValidationList');
                const conflictPanel = document.getElementById('scenarioConflictPanel');
                const useServerButton = document.getElementById('useServerScenarioButton');
                const retrySaveButton = document.getElementById('retryScenarioSaveButton');
                const outline = document.getElementById('scenarioOutline');
                const announcement = document.getElementById('scenarioAnnouncement');
                const nodeTokens = new WeakMap();
                let nextNodeToken = 1;
                let componentIdentifier = null;
                let resource = null;
                let baselineDocument = null;
                let draftDocument = null;
                let selectedId = null;
                let dirty = false;
                let conflictCurrent = null;
                let loadSequence = 0;
                let previewTimer = 0;
                let savePending = false;

                function clone(value) {
                    return value === null || typeof value === 'undefined'
                        ? value
                        : JSON.parse(JSON.stringify(value));
                }

                function normalizeNodeMaps(node) {
                    if (!node || node.type !== 'component') return node;
                    node.arguments = node.arguments && !Array.isArray(node.arguments) ? node.arguments : {};
                    node.slots = node.slots && !Array.isArray(node.slots) ? node.slots : {};
                    for (const nodes of Object.values(node.slots)) {
                        if (!Array.isArray(nodes)) continue;
                        for (const child of nodes) normalizeNodeMaps(child);
                    }
                    return node;
                }

                function normalizeDocumentMaps(documentValue) {
                    const normalized = clone(documentValue);
                    if (!normalized || !Array.isArray(normalized.scenarios)) return normalized;
                    for (const scenario of normalized.scenarios) {
                        scenario.arguments = scenario.arguments && !Array.isArray(scenario.arguments) ? scenario.arguments : {};
                        scenario.slots = scenario.slots && !Array.isArray(scenario.slots) ? scenario.slots : {};
                        for (const nodes of Object.values(scenario.slots)) {
                            if (!Array.isArray(nodes)) continue;
                            for (const node of nodes) normalizeNodeMaps(node);
                        }
                    }
                    return normalized;
                }

                function pointerEscape(value) {
                    return String(value).replace(/~/g, '~0').replace(/\//g, '~1');
                }

                function announce(message) {
                    announcement.textContent = '';
                    window.setTimeout(() => {
                        announcement.textContent = message;
                    }, 10);
                }

                function resourceUrl(identifier) {
                    const source = String(state.scenarioPath);
                    const hashOffset = source.indexOf('#');
                    const fragment = hashOffset === -1 ? '' : source.slice(hashOffset);
                    const resource = hashOffset === -1 ? source : source.slice(0, hashOffset);
                    const queryOffset = resource.indexOf('?');
                    const resourcePath = queryOffset === -1 ? resource : resource.slice(0, queryOffset);
                    const parameters = new URLSearchParams(queryOffset === -1 ? '' : resource.slice(queryOffset + 1));
                    parameters.set('component', identifier);
                    return resourcePath + '?' + parameters.toString() + fragment;
                }

                function selectedScenarioIndex() {
                    if (!draftDocument || !Array.isArray(draftDocument.scenarios)) return -1;
                    return draftDocument.scenarios.findIndex((scenario) => scenario.id === selectedId);
                }

                function selectedScenario() {
                    const index = selectedScenarioIndex();
                    return index === -1 ? null : draftDocument.scenarios[index];
                }

                function componentDefinition(identifier) {
                    return componentByIdentifier.get(identifier) || null;
                }

                function updateDirtyState() {
                    dirty = Boolean(draftDocument && baselineDocument)
                        && JSON.stringify(draftDocument) !== JSON.stringify(baselineDocument);
                    dirtyStatus.textContent = dirty ? uiLabel('scenario.unsaved') : uiLabel('scenario.clean');
                    dirtyStatus.dataset.dirty = String(dirty);
                    updateButtons();
                }

                function updateButtons() {
                    const writable = Boolean(resource && resource.writable);
                    const hasScenario = Boolean(selectedScenario());
                    mutationToolbar.hidden = !writable;
                    readonlyNotice.hidden = writable;
                    createButton.disabled = !writable || savePending;
                    renameButton.disabled = !writable || !hasScenario || savePending;
                    resetButton.disabled = !writable || !dirty || savePending;
                    saveButton.disabled = !writable || !dirty || savePending;
                    select.disabled = !draftDocument || draftDocument.scenarios.length === 0;
                    if (!writable && resource) {
                        readonlyNotice.textContent = uiLabel('scenario.readOnly');
                    }
                }

                function renderScenarioSelect() {
                    clearElement(select);
                    const scenarios = draftDocument && Array.isArray(draftDocument.scenarios)
                        ? draftDocument.scenarios
                        : [];
                    if (scenarios.length === 0) {
                        const option = document.createElement('option');
                        option.value = '';
                        option.textContent = uiLabel('scenario.none');
                        select.append(option);
                        selectedId = null;
                        updateButtons();
                        return;
                    }
                    if (!scenarios.some((scenario) => scenario.id === selectedId)) {
                        selectedId = scenarios[0].id;
                    }
                    for (const scenario of scenarios) {
                        const option = document.createElement('option');
                        option.value = scenario.id;
                        option.textContent = scenario.label;
                        option.selected = scenario.id === selectedId;
                        select.append(option);
                    }
                    updateButtons();
                }

                function hideForms() {
                    createForm.hidden = true;
                    renameForm.hidden = true;
                }

                function clearValidation() {
                    validationSummary.hidden = true;
                    clearElement(validationList);
                }

                function focusPointer(pointer) {
                    const candidates = Array.from(document.querySelectorAll('[data-scenario-pointer]'));
                    let current = pointer;
                    while (current !== '') {
                        const target = candidates.find((candidate) => candidate.dataset.scenarioPointer === current);
                        if (target) {
                            const focusTarget = target.matches('input, textarea, select, button, a[href]')
                                ? target
                                : target.querySelector('input, textarea, select, button, a[href]');
                            (focusTarget || target).focus();
                            return;
                        }
                        current = current.replace(/\/[^/]*$/, '');
                    }
                    validationSummary.focus();
                }

                function showViolations(violations, message = uiLabel('scenario.invalid')) {
                    clearElement(validationList);
                    const entries = Array.isArray(violations) && violations.length > 0
                        ? violations
                        : [{ code: 'scenario_validation_failed', path: '', message }];
                    for (const violation of entries) {
                        const item = document.createElement('li');
                        const link = document.createElement('a');
                        link.href = '#';
                        link.textContent = violation.message + (violation.path ? ' (' + violation.path + ')' : '');
                        link.addEventListener('click', (event) => {
                            event.preventDefault();
                            focusPointer(violation.path || '');
                        });
                        item.append(link);
                        validationList.append(item);
                    }
                    validationSummary.hidden = false;
                    validationSummary.focus();
                    announce(message);
                }

                function nodeToken(node) {
                    if (!nodeTokens.has(node)) nodeTokens.set(node, 'scenario-node-' + nextNodeToken++);
                    return nodeTokens.get(node);
                }

                function pathPointer(path) {
                    const scenarioIndex = selectedScenarioIndex();
                    let pointer = '/scenarios/' + scenarioIndex + '/slots';
                    for (let index = 0; index < path.length; index += 2) {
                        pointer += '/' + pointerEscape(path[index]) + '/' + path[index + 1];
                        if (index + 2 < path.length) pointer += '/slots';
                    }
                    return pointer;
                }

                function location(path) {
                    const scenario = selectedScenario();
                    if (!scenario || path.length < 2) return null;
                    let slots = scenario.slots;
                    let ownerIdentifier = componentIdentifier;
                    let ancestors = [componentIdentifier];
                    let result = null;
                    for (let offset = 0; offset < path.length; offset += 2) {
                        const slotName = path[offset];
                        const nodeIndex = path[offset + 1];
                        const nodes = Array.isArray(slots[slotName]) ? slots[slotName] : [];
                        const node = nodes[nodeIndex];
                        if (!node) return null;
                        result = { nodes, nodeIndex, node, slotName, ownerIdentifier, ancestors: [...ancestors] };
                        slots = node.slots || {};
                        ownerIdentifier = node.type === 'component' ? node.component : ownerIdentifier;
                        if (node.type === 'component') ancestors = [...ancestors, node.component];
                    }
                    return result;
                }

                function slotPolicy(ownerIdentifier, slotName) {
                    const owner = componentDefinition(ownerIdentifier);
                    return owner && owner.authoring && owner.authoring.slots[slotName]
                        ? owner.authoring.slots[slotName]
                        : { text: true, components: [], categories: [] };
                }

                function nodeAllowed(node, ownerIdentifier, slotName, ancestors) {
                    const policy = slotPolicy(ownerIdentifier, slotName);
                    if (node.type === 'text') return policy.text === true;
                    if (node.type !== 'component' || ancestors.includes(node.component)) return false;
                    const category = node.component.split('.', 1)[0];
                    return policy.components.includes(node.component) || policy.categories.includes(category);
                }

                function allowedComponents(ownerIdentifier, slotName, ancestors) {
                    const policy = slotPolicy(ownerIdentifier, slotName);
                    return state.components.filter((component) => {
                        const category = component.identifier.split('.', 1)[0];
                        return !ancestors.includes(component.identifier)
                            && (policy.components.includes(component.identifier) || policy.categories.includes(category));
                    });
                }

                function defaultArguments(identifier) {
                    const component = componentDefinition(identifier);
                    return component ? clone(component.schema.context.arguments || {}) : {};
                }

                function scheduleScenarioPreview() {
                    window.clearTimeout(previewTimer);
                    previewTimer = window.setTimeout(() => renderSelected(), 120);
                }

                function structuralChange(message, focusNode = null) {
                    clearValidation();
                    updateDirtyState();
                    renderOutline();
                    scheduleScenarioPreview();
                    announce(message);
                    if (focusNode) {
                        const token = nodeToken(focusNode);
                        window.requestAnimationFrame(() => {
                            const item = document.querySelector('[data-node-token="' + token + '"]');
                            const target = item ? item.querySelector('textarea, input, select, button') : null;
                            if (target) target.focus();
                        });
                    }
                }

                function actionButton(label, action, disabled, handler) {
                    const button = document.createElement('button');
                    button.type = 'button';
                    button.textContent = label;
                    button.dataset.nodeAction = action;
                    button.disabled = disabled;
                    button.addEventListener('click', handler);
                    return button;
                }

                function readArgumentValue(input, control) {
                    return readInspectorValue(input, control);
                }

                function argumentField(node, controlName, control, pointer, ownerComponent = null) {
                    const wrapper = document.createElement('div');
                    wrapper.className = 'scenario-node-field';
                    const inputId = nodeToken(node) + '-argument-' + controlName.replace(/[^a-z0-9_-]/gi, '-');
                    const value = Object.hasOwn(node.arguments, controlName)
                        ? node.arguments[controlName]
                        : control.defaultValue;
                    const input = createInspectorInput(control, inputId, value, resource.writable);
                    input.dataset.scenarioPointer = pointer;
                    const label = document.createElement('label');
                    label.htmlFor = inputId;
                    label.textContent = (control.control.label || controlName)
                        + (control.type.required ? ' (' + uiLabel('scenario.required') + ')' : '');
                    const update = () => {
                        if (!validateInspectorInput(input, control)) {
                            showViolations([{
                                code: 'control_invalid_value',
                                path: pointer,
                                message: input.validationMessage || uiLabel('control.invalidValue'),
                            }], uiLabel('control.invalidValue'));
                            return;
                        }
                        node.arguments[controlName] = readArgumentValue(input, control);
                        clearValidation();
                        updateDirtyState();
                        scheduleScenarioPreview();
                    };
                    input.addEventListener(['boolean', 'select', 'multiselect', 'color'].includes(control.control.type) ? 'change' : 'input', update);
                    if (control.control.type === 'boolean') {
                        wrapper.classList.add('checkbox-field');
                        wrapper.append(input, label);
                    } else {
                        wrapper.append(label, input);
                    }
                    const component = ownerComponent || componentDefinition(node.component);
                    if (component) appendInspectorDisclosure(wrapper, component, controlName, control, input);
                    return wrapper;
                }

                function renderNode(node, path, depth) {
                    const item = document.createElement('li');
                    const pointer = pathPointer(path);
                    const token = nodeToken(node);
                    item.className = 'scenario-node';
                    item.id = token;
                    item.role = 'treeitem';
                    item.setAttribute('aria-level', String(depth));
                    item.dataset.nodeToken = token;
                    item.dataset.scenarioPointer = pointer;
                    const heading = document.createElement('div');
                    heading.className = 'scenario-node-heading';
                    const kind = document.createElement('span');
                    kind.className = 'scenario-node-kind';
                    kind.textContent = node.type === 'text' ? uiLabel('scenario.text') : node.component;
                    const actions = document.createElement('div');
                    actions.className = 'scenario-node-actions';
                    const entry = location(path);
                    const writable = Boolean(resource.writable);
                    actions.append(
                        actionButton(uiLabel('action.moveUp'), 'move-up', !writable || entry.nodeIndex === 0, () => {
                            const current = location(path);
                            const moved = current.nodes.splice(current.nodeIndex, 1)[0];
                            current.nodes.splice(current.nodeIndex - 1, 0, moved);
                            structuralChange(uiLabel('scenario.nodeMovedUp'), moved);
                        }),
                        actionButton(uiLabel('action.moveDown'), 'move-down', !writable || entry.nodeIndex >= entry.nodes.length - 1, () => {
                            const current = location(path);
                            const moved = current.nodes.splice(current.nodeIndex, 1)[0];
                            current.nodes.splice(current.nodeIndex + 1, 0, moved);
                            structuralChange(uiLabel('scenario.nodeMovedDown'), moved);
                        }),
                        actionButton(uiLabel('action.indent'), 'indent', !writable || !canIndent(path), () => indentNode(path)),
                        actionButton(uiLabel('action.outdent'), 'outdent', !writable || path.length <= 2 || !canOutdent(path), () => outdentNode(path)),
                        actionButton(uiLabel('action.remove'), 'remove', !writable, () => {
                            const current = location(path);
                            current.nodes.splice(current.nodeIndex, 1);
                            structuralChange(uiLabel('scenario.nodeRemoved'));
                            outline.focus();
                        }),
                    );
                    heading.append(kind, actions);
                    item.append(heading);

                    if (node.type === 'text') {
                        const label = document.createElement('label');
                        const inputId = token + '-text';
                        label.htmlFor = inputId;
                        label.className = 'sr-only';
                        label.textContent = uiLabel('scenario.textContent');
                        const input = document.createElement('textarea');
                        input.id = inputId;
                        input.className = 'scenario-text-input';
                        input.value = node.text;
                        input.disabled = !writable;
                        input.dataset.scenarioPointer = pointer + '/text';
                        input.addEventListener('input', () => {
                            node.text = input.value;
                            clearValidation();
                            updateDirtyState();
                            scheduleScenarioPreview();
                        });
                        item.append(label, input);
                        return item;
                    }

                    const component = componentDefinition(node.component);
                    node.arguments = node.arguments && typeof node.arguments === 'object' ? node.arguments : {};
                    node.slots = node.slots && typeof node.slots === 'object' ? node.slots : {};
                    if (component) {
                        const fields = document.createElement('div');
                        fields.className = 'scenario-node-fields';
                        for (const [controlName, control] of Object.entries(component.schema.controls.arguments)) {
                            fields.append(argumentField(
                                node,
                                controlName,
                                control,
                                pointer + '/arguments/' + pointerEscape(controlName),
                                component,
                            ));
                        }
                        if (fields.childElementCount > 0) item.append(fields);
                        const children = document.createElement('div');
                        children.className = 'scenario-node-children';
                        const ancestorIds = location(path).ancestors.concat(node.component);
                        for (const slotName of Object.keys(component.authoring.slots)) {
                            renderSlot(children, node.component, slotName, node.slots[slotName] || [], [...path, slotName], depth + 1, ancestorIds);
                        }
                        if (children.childElementCount > 0) item.append(children);
                    }
                    return item;
                }

                function renderSlot(container, ownerIdentifier, slotName, nodes, pathPrefix, depth, ancestors) {
                    const section = document.createElement('section');
                    section.className = 'scenario-slot';
                    section.role = 'treeitem';
                    section.setAttribute('aria-level', String(depth));
                    section.setAttribute('aria-expanded', 'true');
                    const heading = document.createElement('div');
                    heading.className = 'scenario-slot-heading';
                    const title = document.createElement('h4');
                    title.textContent = uiLabel('scenario.slot', { slot: slotName });
                    const policyText = document.createElement('span');
                    policyText.className = 'scenario-slot-policy';
                    const policy = slotPolicy(ownerIdentifier, slotName);
                    const candidates = allowedComponents(ownerIdentifier, slotName, ancestors);
                    policyText.textContent = [
                        policy.text ? uiLabel('scenario.policyText') : '',
                        candidates.length > 0 ? uiLabel('scenario.policyComponents') : ''
                    ].filter(Boolean).join(' + ') || uiLabel('scenario.policyNone');
                    heading.append(title, policyText);
                    section.append(heading);
                    const list = document.createElement('ol');
                    list.className = 'scenario-node-list';
                    list.role = 'group';
                    for (const [index, node] of nodes.entries()) {
                        list.append(renderNode(node, [...pathPrefix, index], depth + 1));
                    }
                    if (nodes.length === 0) {
                        const empty = document.createElement('li');
                        empty.className = 'scenario-empty-slot';
                        empty.textContent = uiLabel('scenario.emptySlot');
                        list.append(empty);
                    }
                    section.append(list);
                    if (resource.writable) {
                        const insert = document.createElement('div');
                        insert.className = 'scenario-slot-insert';
                        const slotActions = document.createElement('div');
                        slotActions.className = 'scenario-slot-actions';
                        if (policy.text) {
                            const addText = actionButton(uiLabel('action.addText'), 'insert-text', false, () => {
                                const next = { type: 'text', text: '' };
                                nodes.push(next);
                                if (pathPrefix.length > 1) {
                                    const owner = location(pathPrefix.slice(0, -1));
                                    owner.node.slots[slotName] = nodes;
                                } else {
                                    selectedScenario().slots[slotName] = nodes;
                                }
                                structuralChange(uiLabel('scenario.textInserted'), next);
                            });
                            addText.dataset.slotName = slotName;
                            slotActions.append(addText);
                        }
                        if (candidates.length > 0) {
                            const selectId = 'insert-' + ownerIdentifier.replace(/[^a-z0-9_-]/gi, '-') + '-' + pathPrefix.join('-').replace(/[^a-z0-9_-]/gi, '-') + '-' + depth;
                            const label = document.createElement('label');
                            label.htmlFor = selectId;
                            label.textContent = uiLabel('scenario.componentToInsert');
                            const componentSelect = document.createElement('select');
                            componentSelect.id = selectId;
                            componentSelect.dataset.insertComponent = slotName;
                            for (const candidate of candidates) {
                                const option = document.createElement('option');
                                option.value = candidate.identifier;
                                option.textContent = candidate.lifecycle && ['deprecated', 'removed'].includes(candidate.lifecycle.status)
                                    ? uiLabel('scenario.obsoleteOption', {
                                        component: candidate.displayName,
                                        status: candidate.lifecycle.status,
                                    })
                                    : candidate.displayName;
                                componentSelect.append(option);
                            }
                            const addComponent = actionButton(uiLabel('action.addComponent'), 'insert-component', false, () => {
                                const identifier = componentSelect.value;
                                const candidate = componentDefinition(identifier);
                                if (candidate && candidate.lifecycle && ['deprecated', 'removed'].includes(candidate.lifecycle.status)) {
                                    const message = candidate.lifecycle.replacement
                                        ? uiLabel('scenario.obsoleteInsertionReplacement', {
                                            component: candidate.displayName,
                                            status: candidate.lifecycle.status,
                                            replacement: candidate.lifecycle.replacement,
                                        })
                                        : uiLabel('scenario.obsoleteInsertion', {
                                            component: candidate.displayName,
                                            status: candidate.lifecycle.status,
                                        });
                                    if (!window.confirm(message)) {
                                        announce(message);
                                        return;
                                    }
                                }
                                const next = {
                                    type: 'component',
                                    component: identifier,
                                    arguments: defaultArguments(identifier),
                                    slots: {},
                                };
                                nodes.push(next);
                                if (pathPrefix.length > 1) {
                                    const owner = location(pathPrefix.slice(0, -1));
                                    owner.node.slots[slotName] = nodes;
                                } else {
                                    selectedScenario().slots[slotName] = nodes;
                                }
                                structuralChange(uiLabel('scenario.componentInserted'), next);
                            });
                            addComponent.dataset.slotName = slotName;
                            insert.append(label, componentSelect);
                            slotActions.append(addComponent);
                        }
                        insert.append(slotActions);
                        section.append(insert);
                    }
                    container.append(section);
                }

                function canIndent(path) {
                    const current = location(path);
                    if (!current || current.nodeIndex === 0) return false;
                    const previous = current.nodes[current.nodeIndex - 1];
                    if (!previous || previous.type !== 'component') return false;
                    const previousDefinition = componentDefinition(previous.component);
                    if (!previousDefinition || !previousDefinition.authoring) return false;
                    const ancestors = current.ancestors.concat(previous.component);
                    return Object.keys(previousDefinition.authoring.slots).some((slotName) => (
                        nodeAllowed(current.node, previous.component, slotName, ancestors)
                    ));
                }

                function indentNode(path) {
                    const current = location(path);
                    const previous = current.nodes[current.nodeIndex - 1];
                    const previousDefinition = componentDefinition(previous.component);
                    const ancestors = current.ancestors.concat(previous.component);
                    const targetSlot = Object.keys(previousDefinition.authoring.slots).find((slotName) => (
                        nodeAllowed(current.node, previous.component, slotName, ancestors)
                    ));
                    if (!targetSlot) return;
                    const moved = current.nodes.splice(current.nodeIndex, 1)[0];
                    previous.slots = previous.slots || {};
                    previous.slots[targetSlot] = previous.slots[targetSlot] || [];
                    previous.slots[targetSlot].push(moved);
                    structuralChange(uiLabel('scenario.nodeIndented', { component: previous.component }), moved);
                }

                function canOutdent(path) {
                    if (path.length <= 2) return false;
                    const current = location(path);
                    const parent = location(path.slice(0, -2));
                    return Boolean(current && parent && nodeAllowed(
                        current.node,
                        parent.ownerIdentifier,
                        parent.slotName,
                        parent.ancestors,
                    ));
                }

                function outdentNode(path) {
                    const current = location(path);
                    const parent = location(path.slice(0, -2));
                    if (!current || !parent || !canOutdent(path)) return;
                    const moved = current.nodes.splice(current.nodeIndex, 1)[0];
                    parent.nodes.splice(parent.nodeIndex + 1, 0, moved);
                    structuralChange(uiLabel('scenario.nodeOutdented'), moved);
                }

                function renderOutline() {
                    clearElement(outline);
                    const scenario = selectedScenario();
                    const component = componentDefinition(componentIdentifier);
                    if (!scenario || !component || !component.authoring) {
                        const empty = document.createElement('p');
                        empty.className = 'scenario-empty-slot';
                        empty.textContent = draftDocument ? uiLabel('scenario.selectOrCreate') : uiLabel('scenario.loading');
                        outline.append(empty);
                        return;
                    }
                    scenario.arguments = scenario.arguments && typeof scenario.arguments === 'object' ? scenario.arguments : {};
                    scenario.slots = scenario.slots && typeof scenario.slots === 'object' ? scenario.slots : {};
                    appendComponentControlDiagnostics(outline, component);
                    const argumentControls = component.schema.controls.arguments || {};
                    if (Object.keys(argumentControls).length > 0) {
                        const argumentSection = document.createElement('section');
                        argumentSection.className = 'scenario-root-arguments';
                        const heading = document.createElement('h4');
                        heading.textContent = uiLabel('control.scenarioArguments');
                        const fields = document.createElement('div');
                        fields.className = 'scenario-node-fields';
                        for (const [controlName, control] of Object.entries(argumentControls)) {
                            fields.append(argumentField(
                                scenario,
                                controlName,
                                control,
                                '/scenarios/' + selectedScenarioIndex() + '/arguments/' + pointerEscape(controlName),
                                component,
                            ));
                        }
                        argumentSection.append(heading, fields);
                        outline.append(argumentSection);
                    }
                    for (const slotName of Object.keys(component.authoring.slots)) {
                        const nodes = Array.isArray(scenario.slots[slotName]) ? scenario.slots[slotName] : [];
                        renderSlot(outline, componentIdentifier, slotName, nodes, [slotName], 1, [componentIdentifier]);
                    }
                    if (Object.keys(component.authoring.slots).length === 0) {
                        const empty = document.createElement('p');
                        empty.className = 'scenario-empty-slot';
                        empty.textContent = uiLabel('scenario.noSlots');
                        outline.append(empty);
                    }
                }

                async function renderSelected() {
                    const scenario = selectedScenario();
                    if (componentIdentifier !== currentIdentifier) return;
                    try {
                        if (!scenario) {
                            await renderPreview();
                            return;
                        }
                        await renderPreview({
                            arguments: clone(scenario.arguments || {}),
                            slots: clone(scenario.slots || {}),
                            components: {},
                        });
                    } catch (error) {
                        setStatus(uiLabel('status.error'), true);
                    }
                }

                function applyResource(payload, preserveSelection = true) {
                    const previousSelection = preserveSelection ? selectedId : null;
                    resource = {
                        component: payload.component,
                        writable: payload.writable === true,
                        revision: payload.revision ?? null,
                    };
                    baselineDocument = normalizeDocumentMaps(payload.document);
                    draftDocument = clone(baselineDocument);
                    selectedId = previousSelection && draftDocument.scenarios.some((scenario) => scenario.id === previousSelection)
                        ? previousSelection
                        : (draftDocument.scenarios[0] ? draftDocument.scenarios[0].id : null);
                    conflictCurrent = null;
                    conflictPanel.hidden = true;
                    hideForms();
                    clearValidation();
                    capability.textContent = resource.writable ? uiLabel('scenario.writesEnabled') : uiLabel('scenario.previewReadOnly');
                    renderScenarioSelect();
                    updateDirtyState();
                    renderOutline();
                    renderSelected();
                }

                async function loadComponent(identifier) {
                    const sequence = ++loadSequence;
                    window.clearTimeout(previewTimer);
                    window.clearTimeout(renderTimer);
                    if (activeRenderController) {
                        activeRenderController.abort();
                        activeRenderController = null;
                    }
                    componentIdentifier = identifier;
                    resource = null;
                    baselineDocument = null;
                    draftDocument = null;
                    selectedId = null;
                    dirty = false;
                    capability.textContent = uiLabel('scenario.loadingCapability');
                    dirtyStatus.textContent = uiLabel('scenario.clean');
                    dirtyStatus.dataset.dirty = 'false';
                    hideForms();
                    clearValidation();
                    conflictPanel.hidden = true;
                    renderScenarioSelect();
                    renderOutline();
                    if (!identifier) {
                        capability.textContent = uiLabel('component.none');
                        await renderPreview();
                        return;
                    }
                    setStatus(uiLabel('status.rendering'), false);
                    renderButton.disabled = true;
                    try {
                        const response = await fetch(resourceUrl(identifier), {
                            method: 'GET',
                            headers: { Accept: 'application/json' },
                        });
                        const payload = await response.json();
                        if (sequence !== loadSequence) return;
                        if (!response.ok) {
                            throw new Error(payload.error && payload.error.message ? payload.error.message : uiLabel('scenario.requestFailed'));
                        }
                        applyResource(payload, false);
                        announce(resource.writable ? uiLabel('scenario.editorReady') : uiLabel('scenario.readOnlyReady'));
                    } catch (error) {
                        if (sequence !== loadSequence) return;
                        capability.textContent = uiLabel('scenario.loadFailed');
                        readonlyNotice.hidden = false;
                        readonlyNotice.textContent = error instanceof Error ? error.message : String(error);
                        showViolations([], readonlyNotice.textContent);
                        updateButtons();
                        await renderPreview();
                    }
                }

                async function save() {
                    if (!resource || !resource.writable || !draftDocument || savePending) return;
                    savePending = true;
                    clearValidation();
                    conflictPanel.hidden = true;
                    updateButtons();
                    setStatus(uiLabel('scenario.saving'), false);
                    try {
                        const response = await fetch(resourceUrl(componentIdentifier), {
                            method: 'PUT',
                            headers: {
                                'Content-Type': 'application/json',
                                Accept: 'application/json',
                            },
                            body: JSON.stringify({
                                expectedRevision: resource.revision,
                                document: draftDocument,
                            }),
                        });
                        const payload = await response.json();
                        if (response.status === 409 && payload.current) {
                            conflictCurrent = payload.current;
                            conflictPanel.hidden = false;
                            conflictPanel.focus();
                            setStatus(uiLabel('scenario.conflict'), true);
                            announce(uiLabel('scenario.conflictAnnouncement'));
                            return;
                        }
                        if (!response.ok) {
                            const error = payload.error || {};
                            showViolations(error.violations || [], error.message || uiLabel('scenario.saveFailed'));
                            setStatus(uiLabel('scenario.invalidStatus'), true);
                            return;
                        }
                        applyResource(payload, true);
                        setStatus(uiLabel('scenario.saved'), false);
                        announce(uiLabel('scenario.savedAnnouncement'));
                    } catch (error) {
                        showViolations([], error instanceof Error ? error.message : String(error));
                        setStatus(uiLabel('scenario.saveFailedStatus'), true);
                    } finally {
                        savePending = false;
                        updateButtons();
                    }
                }

                function openCreateForm() {
                    renameForm.hidden = true;
                    createForm.hidden = false;
                    createId.value = '';
                    createLabel.value = '';
                    createId.focus();
                }

                function openRenameForm() {
                    const scenario = selectedScenario();
                    if (!scenario) return;
                    createForm.hidden = true;
                    renameForm.hidden = false;
                    renameLabel.value = scenario.label;
                    renameLabel.focus();
                    renameLabel.select();
                }

                createForm.addEventListener('submit', (event) => {
                    event.preventDefault();
                    if (!resource.writable) return;
                    const id = createId.value.trim();
                    const label = createLabel.value.trim();
                    const violations = [];
                    if (!/^[a-z0-9]+(?:-[a-z0-9]+)*$/.test(id) || id.length > 64) {
                        violations.push({ code: 'invalid_scenario_id', path: '/scenarios', message: uiLabel('scenario.invalidTechnicalId') });
                    }
                    if (draftDocument.scenarios.some((scenario) => scenario.id === id)) {
                        violations.push({ code: 'duplicate_scenario_id', path: '/scenarios', message: uiLabel('scenario.duplicateTechnicalId') });
                    }
                    if (label === '' || Array.from(label).length > 120) {
                        violations.push({ code: 'invalid_label', path: '/scenarios', message: uiLabel('scenario.invalidLabel') });
                    }
                    if (violations.length > 0) {
                        showViolations(violations);
                        return;
                    }
                    const component = componentDefinition(componentIdentifier);
                    const slots = {};
                    for (const slotName of Object.keys(component.authoring.slots)) slots[slotName] = [];
                    draftDocument.scenarios.push({
                        id,
                        label,
                        arguments: clone(component.schema.context.arguments || {}),
                        slots,
                    });
                    selectedId = id;
                    createForm.hidden = true;
                    renderScenarioSelect();
                    structuralChange(uiLabel('scenario.created'));
                });

                renameForm.addEventListener('submit', (event) => {
                    event.preventDefault();
                    const scenario = selectedScenario();
                    if (!resource.writable || !scenario) return;
                    const label = renameLabel.value.trim();
                    if (label === '' || Array.from(label).length > 120) {
                        showViolations([{
                            code: 'invalid_label',
                            path: '/scenarios/' + selectedScenarioIndex() + '/label',
                            message: uiLabel('scenario.invalidLabel'),
                        }]);
                        return;
                    }
                    const authoritativeId = scenario.id;
                    scenario.label = label;
                    scenario.id = authoritativeId;
                    renameForm.hidden = true;
                    renderScenarioSelect();
                    updateDirtyState();
                    scheduleScenarioPreview();
                    announce(uiLabel('scenario.renamed', { id: authoritativeId }));
                });

                for (const cancel of document.querySelectorAll('[data-cancel-scenario-form]')) {
                    cancel.addEventListener('click', () => {
                        hideForms();
                        (cancel.dataset.cancelScenarioForm === 'create' ? createButton : renameButton).focus();
                    });
                }

                select.addEventListener('change', () => {
                    selectedId = select.value || null;
                    hideForms();
                    clearValidation();
                    renderOutline();
                    renderSelected();
                    announce(selectedScenario()
                        ? uiLabel('scenario.selected', { label: selectedScenario().label })
                        : uiLabel('scenario.noneSelected'));
                });
                createButton.addEventListener('click', openCreateForm);
                renameButton.addEventListener('click', openRenameForm);
                resetButton.addEventListener('click', () => {
                    const previousId = selectedId;
                    draftDocument = clone(baselineDocument);
                    selectedId = draftDocument.scenarios.some((scenario) => scenario.id === previousId)
                        ? previousId
                        : (draftDocument.scenarios[0] ? draftDocument.scenarios[0].id : null);
                    conflictPanel.hidden = true;
                    clearValidation();
                    hideForms();
                    renderScenarioSelect();
                    updateDirtyState();
                    renderOutline();
                    renderSelected();
                    resetButton.focus();
                    announce(uiLabel('scenario.reset'));
                });
                saveButton.addEventListener('click', save);
                useServerButton.addEventListener('click', () => {
                    if (!conflictCurrent) return;
                    applyResource(conflictCurrent, true);
                    setStatus(uiLabel('scenario.serverLoaded'), false);
                    announce(uiLabel('scenario.serverLoadedAnnouncement'));
                });
                retrySaveButton.addEventListener('click', () => {
                    if (!conflictCurrent) return;
                    resource.revision = conflictCurrent.revision;
                    conflictPanel.hidden = true;
                    conflictCurrent = null;
                    save();
                });

                function selectInspector(name, focus) {
                    const scenarioSelected = name === 'scenario';
                    const changed = scenarioPanel.hidden === scenarioSelected;
                    scenarioTab.setAttribute('aria-selected', String(scenarioSelected));
                    scenarioTab.tabIndex = scenarioSelected ? 0 : -1;
                    contextTab.setAttribute('aria-selected', String(!scenarioSelected));
                    contextTab.tabIndex = scenarioSelected ? -1 : 0;
                    scenarioPanel.hidden = !scenarioSelected;
                    contextPanel.hidden = scenarioSelected;
                    if (focus) (scenarioSelected ? scenarioTab : contextTab).focus();
                    if (changed && resource) renderSelected();
                }

                scenarioTab.addEventListener('click', () => selectInspector('scenario', false));
                contextTab.addEventListener('click', () => selectInspector('context', false));
                for (const [index, tab] of [scenarioTab, contextTab].entries()) {
                    tab.addEventListener('keydown', (event) => {
                        if (!['ArrowLeft', 'ArrowRight', 'Home', 'End'].includes(event.key)) return;
                        const next = event.key === 'Home' ? 0 : event.key === 'End' ? 1 : index === 0 ? 1 : 0;
                        selectInspector(next === 0 ? 'scenario' : 'context', true);
                        event.preventDefault();
                    });
                }

                window.addEventListener('beforeunload', (event) => {
                    if (!dirty) return;
                    event.preventDefault();
                    event.returnValue = '';
                });

                const api = {
                    loadComponent,
                    renderSelected,
                    exportContext() {
                        const scenario = selectedScenario();
                        if (!scenario || componentIdentifier !== currentIdentifier) return null;
                        return {
                            arguments: clone(scenario.arguments || {}),
                            slots: clone(scenario.slots || {}),
                            components: {},
                        };
                    },
                    mayLeave() {
                        return !dirty || window.confirm(uiLabel('scenario.discard'));
                    },
                    inspect() {
                        const scenario = selectedScenario();
                        return {
                            component: componentIdentifier,
                            writable: Boolean(resource && resource.writable),
                            revision: resource ? resource.revision : null,
                            selectedId,
                            selectedLabel: scenario ? scenario.label : null,
                            dirty,
                            document: clone(draftDocument),
                            baseline: clone(baselineDocument),
                            conflict: conflictCurrent !== null,
                        };
                    },
                };
                window.Typo3FractalScenarioAuthoring = api;
                selectInspector('scenario', false);
                loadComponent(currentIdentifier);
                return api;
            })();
JAVASCRIPT;
    }
}
