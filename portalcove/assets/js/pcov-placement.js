/* global wp: false */
/** Native saved-object placement controls; previews never invoke runtime renderers. */
(function () {
    'use strict';
    var element = wp.element;
    var create = element.createElement;
    var translate = wp.i18n.__;
    var claims = {};
    var definitions = {
        portal: {title: translate('Portal', 'portalcove'), description: translate('Place a saved portal with its full navigation shell.', 'portalcove')},
        form: {title: translate('Form', 'portalcove'), description: translate('Place a saved form with its current permissions and workflow.', 'portalcove')},
        dashboard: {title: translate('Content dashboard', 'portalcove'), description: translate('Place the author content dashboard without portal navigation.', 'portalcove')},
        directory: {title: translate('Directory', 'portalcove'), description: translate('Place a saved directory with its current visibility rules.', 'portalcove')},
        profile: {title: translate('Profile', 'portalcove'), description: translate('Place a supported saved profile component.', 'portalcove')}
    };
    function pcovPositive(value) {
        return typeof value === 'number' && isFinite(value) && Math.floor(value) === value && value > 0 && value <= 9007199254740991;
    }
    function pcovPath(component, suffix, params) {
        return '/portalcove/v1/placements/' + component + '/' + suffix + '?' + new window.URLSearchParams(params).toString();
    }
    function pcovFailure(error) {
        return error && typeof error.message === 'string' ? error.message : translate('This component is currently unavailable.', 'portalcove');
    }
    function pcovRegister(component) {
        var definition = definitions[component];
        if (!Object.prototype.hasOwnProperty.call(definitions, component) || wp.blocks.getBlockType('portalcove/' + component)) {
            return;
        }
        function pcovEdit(props) {
            var attributes = props.attributes;
            var id = pcovPositive(attributes.id) ? attributes.id : 0;
            var revision = pcovPositive(attributes.revision) ? attributes.revision : 0;
            var postId = wp.data.useSelect(function (select) {
                var editor = select('core/editor');
                return editor && typeof editor.getCurrentPostId === 'function' ? editor.getCurrentPostId() : 0;
            }, []);
            var searchState = element.useState('');
            var search = searchState[0];
            var setSearch = searchState[1];
            var pageState = element.useState(1);
            var page = pageState[0];
            var setPage = pageState[1];
            var catalogState = element.useState({items: [], total_pages: 0, loading: false, error: ''});
            var catalog = catalogState[0];
            var setCatalog = catalogState[1];
            var previewState = element.useState(null);
            var preview = previewState[0];
            var setPreview = previewState[1];
            var previewStatusState = element.useState({loading: false, error: ''});
            var previewStatus = previewStatusState[0];
            var setPreviewStatus = previewStatusState[1];
            var refreshState = element.useState(0);
            var refresh = refreshState[0];
            var setRefresh = refreshState[1];
            var blockProps = wp.blockEditor.useBlockProps({className: 'pcov-placement-editor'});
            var options;
            element.useEffect(function () {
                var key = attributes.instanceKey;
                if (typeof key !== 'string' || !/^[a-zA-Z0-9_-]{8,80}$/.test(key) || (claims[key] && claims[key] !== props.clientId)) {
                    key = 'pcov-' + String(props.clientId).replace(/[^a-zA-Z0-9_-]/g, '').slice(0, 70);
                    props.setAttributes({instanceKey: key});
                }
                claims[key] = props.clientId;
                return function () {
                    if (claims[key] === props.clientId) {
                        delete claims[key];
                    }
                };
            }, [attributes.instanceKey, props.clientId]);
            element.useEffect(function () {
                var cancelled = false;
                var timer;
                if (!pcovPositive(postId)) {
                    setCatalog({items: [], total_pages: 0, loading: false, error: translate('Save this page before choosing a component.', 'portalcove')});
                    return undefined;
                }
                setCatalog({items: [], total_pages: 0, loading: true, error: ''});
                timer = window.setTimeout(function () {
                    wp.apiFetch({path: pcovPath(component, 'objects', {editor_post_id: postId, search: search, page: page}), method: 'GET'}).then(function (result) {
                        if (cancelled) {
                            return;
                        }
                        if (!result || !Array.isArray(result.items) || result.items.length > 20 || typeof result.total_pages !== 'number' || result.total_pages < 0 || result.total_pages > 1000 || Math.floor(result.total_pages) !== result.total_pages || result.page !== page || result.items.some(function (item) { return !item || item.component !== component || !pcovPositive(item.id) || !pcovPositive(item.revision) || typeof item.label !== 'string' || item.enabled !== true; })) {
                            throw new Error(translate('The saved component list could not be read.', 'portalcove'));
                        }
                        setCatalog({items: result.items, total_pages: result.total_pages, loading: false, error: ''});
                    }).catch(function (error) {
                        if (!cancelled) {
                            setCatalog({items: [], total_pages: 0, loading: false, error: pcovFailure(error)});
                        }
                    });
                }, 200);
                return function () {
                    cancelled = true;
                    window.clearTimeout(timer);
                };
            }, [component, postId, search, page]);
            element.useEffect(function () {
                var cancelled = false;
                setPreview(null);
                if (!id || !pcovPositive(postId)) {
                    setPreviewStatus({loading: false, error: ''});
                    return undefined;
                }
                setPreviewStatus({loading: true, error: ''});
                wp.apiFetch({path: pcovPath(component, 'preview', {editor_post_id: postId, id: id, revision: revision}), method: 'GET'}).then(function (result) {
                    if (cancelled) {
                        return;
                    }
                    if (!result || typeof result.html !== 'string' || !result.object || result.object.component !== component || result.object.id !== id || !pcovPositive(result.object.revision) || typeof result.stale !== 'boolean') {
                        throw new Error(translate('The read-only preview could not be read.', 'portalcove'));
                    }
                    setPreview(result);
                    setPreviewStatus({loading: false, error: ''});
                }).catch(function (error) {
                    if (!cancelled) {
                        setPreviewStatus({loading: false, error: pcovFailure(error)});
                    }
                });
                return function () {
                    cancelled = true;
                };
            }, [component, postId, id, revision, refresh]);
            options = [{label: translate('Select a saved component…', 'portalcove'), value: '0'}].concat(catalog.items.map(function (item) { return {label: item.label, value: String(item.id)}; }));
            if (id && !catalog.items.some(function (item) { return item.id === id; })) {
                options.push({label: preview ? preview.object.label : translate('Selected component', 'portalcove'), value: String(id)});
            }
            return create('div', blockProps,
                create('strong', null, definition.title),
                create('p', null, definition.description),
                create(wp.components.TextControl, {label: translate('Search saved components', 'portalcove'), value: search, maxLength: 100, onChange: function (value) { setSearch(value); setPage(1); }}),
                catalog.error ? create(wp.components.Notice, {status: 'error', isDismissible: false}, catalog.error) : null,
                create(wp.components.SelectControl, {label: translate('Saved component', 'portalcove'), value: String(id), options: options, disabled: !pcovPositive(postId), onChange: function (value) { var selected = catalog.items.filter(function (item) { return String(item.id) === value; })[0]; props.setAttributes({id: selected ? selected.id : 0, revision: selected ? selected.revision : 0}); }}),
                catalog.loading ? create(wp.components.Spinner) : null,
                !catalog.loading && !catalog.error && catalog.items.length === 0 ? create('p', null, translate('No permitted saved components match this search.', 'portalcove')) : null,
                create(wp.components.Button, {variant: 'secondary', disabled: catalog.loading || page <= 1, onClick: function () { setPage(page - 1); }}, translate('Previous', 'portalcove')),
                create(wp.components.Button, {variant: 'secondary', disabled: catalog.loading || page >= catalog.total_pages, onClick: function () { setPage(page + 1); }}, translate('Next', 'portalcove')),
                previewStatus.loading ? create(wp.components.Spinner) : null,
                previewStatus.error ? create(wp.components.Notice, {status: 'error', isDismissible: false}, previewStatus.error) : null,
                preview && preview.stale ? create(wp.components.Notice, {status: 'warning', isDismissible: false}, translate('This component changed. Review its current preview before saving.', 'portalcove'), create(wp.components.Button, {variant: 'secondary', onClick: function () { props.setAttributes({revision: preview.object.revision}); }}, translate('Use current configuration', 'portalcove'))) : null,
                id ? create(wp.components.Button, {variant: 'secondary', disabled: previewStatus.loading, onClick: function () { setRefresh(refresh + 1); }}, translate('Refresh preview', 'portalcove')) : null,
                preview ? create('div', null, create('p', null, translate('Read-only preview. Submissions and commands are disabled.', 'portalcove')), create('iframe', {title: translate('Read-only component preview', 'portalcove'), srcDoc: preview.html, sandbox: '', tabIndex: -1, width: '100%', height: '300', style: {pointerEvents: 'none'}})) : null
            );
        }
        wp.blocks.registerBlockType('portalcove/' + component, {
            apiVersion: 3,
            title: definition.title,
            description: definition.description,
            category: 'widgets',
            icon: component === 'form' ? 'feedback' : 'screenoptions',
            attributes: {id: {type: 'integer', default: 0}, revision: {type: 'integer', default: 0}, instanceKey: {type: 'string', default: ''}},
            supports: {html: false, multiple: component !== 'portal', customClassName: false},
            edit: pcovEdit,
            save: function () { return null; }
        });
    }
    window.pcovPlacementEditor = {pcovRegister: pcovRegister};
}());
