( function () {
 'use strict';
 var __ = window.wp.i18n.__;
 var sequence = 0;
 function copy( value ) { return JSON.parse( JSON.stringify( value ) ); }
 function own( object, key ) { return Object.prototype.hasOwnProperty.call( object, key ); }
 function uid( prefix ) { sequence += 1; return prefix + Date.now().toString( 36 ) + '_' + sequence.toString( 36 ) + '_' + Math.random().toString( 36 ).slice( 2, 9 ); }
 function node( tag, text, className ) { var element = document.createElement( tag ); if ( text !== undefined ) { element.textContent = text; } if ( className ) { element.className = className; } return element; }
 function button( text, callback ) { var element = node( 'button', text ); element.type = 'button'; element.addEventListener( 'click', callback ); return element; }
 function createField( type ) {
  var id = uid( 'f_' ); var options = {}; options[ type ] = {};
  if ( type === 'captcha' ) { options[ type ] = { provider: 'turnstile', variant: 'turnstile' }; }
  if ( type === 'repeat' || type === 'table' ) { options[ type ][ type === 'repeat' ? 'children' : 'columns' ] = [ createField( 'text' ) ]; }
  return { id: id, type: type, label: type.replace( /_/g, ' ' ), key: id.slice( 2 ), help: '', binding: { kind: 'none', key: '' }, required: false, read_only: false, hidden: false, default: { source: 'none' }, visibility: { contexts: [ 'post_create', 'post_edit', 'registration', 'profile_edit', 'delegated_user_edit', 'term_create', 'term_edit', 'backend_profile', 'public_profile', 'content_display' ], authentication: 'any', roles: [], plan_ids: [], user_ids: [] }, condition: null, layout: { width: 100, class_tokens: [], element_id: null, icon: { enabled: false, name: '', position: 'before' } }, options: options, placement: { post: 'below_content', profile_menu_id: null }, output: { public: false, email_link: false, locations: [], show_label: true } };
 }
 function changeType( field, type, metadata ) {
  var old = field.options[ field.type ] || {}; var allowed = metadata.typeOptions.properties[ type ].properties || {};
  if ( ! own( field.options, type ) ) { field.options[ type ] = createField( type ).options[ type ]; Object.keys( old ).forEach( function ( key ) { if ( own( allowed, key ) ) { field.options[ type ][ key ] = copy( old[ key ] ); } } ); }
  field.type = type;
  return field;
 }
 function cloneField( source, existingKeys ) {
  var field = copy( source ); var map = {}; var keys = existingKeys.slice();
  function renew( current ) {
   var old = current.id; var key = current.key.slice( 0, 42 ) + '_copy'; var index = 1;
   while ( keys.indexOf( key ) !== -1 ) { index += 1; key = current.key.slice( 0, 40 ) + '_copy_' + index; }
   keys.push( key ); current.id = uid( 'f_' ); map[ old ] = current.id;
   if ( /^(post|user|term)_meta$/.test( current.binding.kind ) && current.binding.key === current.key ) { current.binding.key = key; }
   current.key = key; current.layout.element_id = null;
   Object.keys( current.options ).forEach( function ( type ) { var options = current.options[ type ]; ( options.children || options.columns || [] ).forEach( renew ); } );
  }
  function refs( value ) { if ( ! value || typeof value !== 'object' ) { return; } Object.keys( value ).forEach( function ( key ) { if ( ( key === 'field_id' || key === 'confirm_field' ) && map[ value[ key ] ] ) { value[ key ] = map[ value[ key ] ]; } else { refs( value[ key ] ); } } ); }
  renew( field ); refs( field ); return field;
 }
 function initialise( root ) {
  if ( root.pcovBuilder ) { return; }
  var config;
  try { config = JSON.parse( root.getAttribute( 'data-pcov-builder-config' ) ); } catch ( error ) { root.textContent = __( 'The form editor could not be loaded.', 'portalcove' ); return; }
  root.removeAttribute( 'data-pcov-builder-config' );
  var metadata = config.metadata; var definition = copy( config.definition ); var saved = copy( definition ); var dirty = false; var saving = false; var changedAt = 0; var collapsed = {}; var drag = null; var sampleValues = {}; var activeTab = 'design';
  var feedback = root.querySelector( '[data-pcov-builder-feedback]' ); var fieldsRoot = root.querySelector( '[data-pcov-builder-fields]' ); var layoutRoot = root.querySelector( '[data-pcov-builder-layout]' ); var settingsRoot = root.querySelector( '[data-pcov-builder-settings]' ); var previewRoot = root.querySelector( '[data-pcov-builder-preview]' ); var markup = root.querySelector( '[data-pcov-builder-markup]' );
  function label( key ) { return metadata.labels[ String( key ) ] || String( key ).replace( /_/g, ' ' ); }
  function message( text, error ) { feedback.textContent = text; feedback.classList.toggle( 'pcov-builder-error', !! error ); }
  function changed() { dirty = true; changedAt += 1; root.setAttribute( 'data-pcov-dirty', 'true' ); }
  function resolve( schema ) { return schema.$ref ? metadata[ schema.$ref.split( '/' ).pop() ] : schema; }
  function variantList( schema ) { schema = resolve( schema ); return schema.oneOf || schema.anyOf || null; }
  function empty( schema, depth ) {
   schema = resolve( schema ); depth = depth || 0;
   if ( depth > 8 ) { return null; }
   if ( schema.enum ) { return schema.enum[ 0 ]; }
   if ( schema.const !== undefined ) { return schema.const; }
   if ( schema.oneOf || schema.anyOf ) { return empty( ( schema.oneOf || schema.anyOf )[ 0 ], depth + 1 ); }
   if ( schema.type === 'null' ) { return null; }
   if ( schema.type === 'boolean' ) { return false; }
   if ( schema.type === 'integer' || schema.type === 'number' ) { return schema.minimum || 0; }
   if ( schema.type === 'array' ) { return []; }
   if ( schema.type === 'object' ) { var value = {}; ( schema.required || [] ).forEach( function ( key ) { value[ key ] = key === 'row_id' ? null : empty( schema.properties[ key ], depth + 1 ); } ); if ( own( value, 'id' ) ) { value.id = uid( 'layout_' ); } return value; }
   return '';
  }
  function matches( value, schema ) {
   schema = resolve( schema );
   if ( schema.enum ) { return schema.enum.indexOf( value ) !== -1; }
   if ( schema.const !== undefined ) { return schema.const === value; }
   if ( schema.type === 'null' ) { return value === null; }
   if ( schema.type === 'object' ) { return value !== null && ! Array.isArray( value ) && typeof value === 'object' && Object.keys( schema.properties || {} ).every( function ( key ) { var property = schema.properties[ key ]; return ! own( value, key ) || ! property.enum || property.enum.indexOf( value[ key ] ) !== -1; } ); }
   if ( schema.type === 'array' ) { return Array.isArray( value ); }
   if ( schema.type === 'integer' || schema.type === 'number' ) { return typeof value === 'number'; }
   return schema.type === typeof value;
  }
  function titleVariant( schema, index ) { schema = resolve( schema ); if ( schema.type === 'null' ) { return __( 'Not set', 'portalcove' ); } var props = schema.properties || {}; var key = [ 'source', 'kind' ].find( function ( item ) { return props[ item ] && ( props[ item ].const !== undefined || props[ item ].enum ); } ); if ( key ) { return label( props[ key ].const !== undefined ? props[ key ].const : props[ key ].enum[ 0 ] ); } return label( schema.type || index + 1 ); }
  function defaultShape( field ) { if ( field.type !== 'hidden' ) { return metadata[ 'value_' + field.type ] || { type: 'string' }; } var kind = field.options.hidden.value_type || 'string'; if ( kind === 'boolean' ) { return { type: 'boolean' }; } if ( kind === 'integer' ) { return { type: 'integer', minimum: -9007199254740991 }; } if ( kind === 'choice_many' ) { return { type: 'array', maxItems: 2000, items: metadata.value_select }; } if ( kind === 'choice_one' ) { return metadata.value_select; } if ( kind === 'decimal' ) { return metadata.value_number; } return { type: 'string' }; }
  function primitive( holder, schema, value, set, key ) {
   var input;
   if ( schema.enum ) { input = node( 'select' ); schema.enum.forEach( function ( option ) { var item = node( 'option', label( option ) ); item.value = String( option ); input.appendChild( item ); } ); input.value = String( value ); input.addEventListener( 'change', function () { set( schema.enum[ input.selectedIndex ] ); changed(); } ); }
   else if ( schema.type === 'boolean' ) { input = node( 'input' ); input.type = 'checkbox'; input.checked = value === true; input.addEventListener( 'change', function () { set( input.checked ); changed(); } ); }
   else {
    input = node( /help|html|text|description|message/.test( key ) && key !== 'context' ? 'textarea' : 'input' );
    if ( input.tagName === 'INPUT' ) { input.type = schema.type === 'integer' || schema.type === 'number' ? 'number' : 'text'; }
    if ( schema.maxLength ) { input.maxLength = schema.maxLength; }
    if ( schema.pattern && input.tagName === 'INPUT' ) { input.pattern = schema.pattern; }
    if ( schema.minimum !== undefined ) { input.min = schema.minimum; } if ( schema.maximum !== undefined ) { input.max = schema.maximum; }
    if ( schema.type === 'integer' ) { input.step = '1'; }
    input.value = value === null || value === undefined ? '' : String( value );
    input.addEventListener( 'input', function () { var next = input.value; if ( schema.type === 'integer' || schema.type === 'number' ) { if ( next === '' || ! Number.isSafeInteger( Number( next ) ) ) { input.setCustomValidity( __( 'Enter a whole number.', 'portalcove' ) ); return; } next = Number( next ); } input.setCustomValidity( '' ); set( next ); changed(); } );
   }
   input.id = uid( 'pcov_builder_' ); var caption = node( 'label', schema.title || label( key ) ); caption.htmlFor = input.id; holder.appendChild( caption ); holder.appendChild( input ); return input;
  }
  function workflowReset( path, property, remove ) {
   if ( path !== 'workflow' && path.indexOf( 'workflow.' ) !== 0 ) { return; }
   var settingPath = path === 'workflow' ? property : path.slice( 9 ) + '.' + property;
   definition.payload.workflow_reset = ( definition.payload.workflow_reset || [] ).filter( function ( previousPath ) { return previousPath !== settingPath && previousPath.indexOf( settingPath + '.' ) !== 0 && settingPath.indexOf( previousPath + '.' ) !== 0; } );
   if ( remove ) { definition.payload.workflow_reset.push( settingPath ); }
  }
  function propertyEditor( parent, shape, object, key, path, field ) {
   var schema = resolve( shape ); var holder = node( 'div', undefined, 'pcov-builder-property' ); parent.appendChild( holder );
   if ( key === 'value' && field && ! schema.type && ! schema.enum && ! schema.$ref && ! schema.anyOf && ! schema.oneOf ) { schema = defaultShape( field ); }
   if ( key === 'value' && object.kind === 'rule' ) { var referenced = findField( object.ref.field_id ); if ( /^count_/.test( object.operator ) ) { schema = { type: 'integer', minimum: 0, maximum: 2000 }; } else if ( referenced ) { schema = metadata[ 'value_' + referenced.type ] || { type: 'string' }; if ( [ 'in', 'not_in' ].indexOf( object.operator ) !== -1 ) { schema = { type: 'array', maxItems: 2000, items: schema }; } if ( referenced.type === 'address' && object.ref.part ) { schema = { type: 'string' }; } } }
   function set( value ) { object[ key ] = value; }
   renderValue( holder, schema, object[ key ], set, key, path, field );
  }
  function renderValue( holder, shape, value, set, key, path, field ) {
   var schema = resolve( shape ); var variants = variantList( schema );
   if ( path.indexOf( 'workflow.guest.' ) === 0 && [ 'name_field_id', 'email_field_id', 'url_field_id' ].indexOf( key ) !== -1 ) {
    var fieldTypes = key === 'name_field_id' ? [ 'text' ] : key === 'email_field_id' ? [ 'email', 'secondary_email' ] : [ 'url' ];
    var fieldChoice = node( 'select' ); fieldChoice.id = uid( 'pcov_builder_' ); var fieldCaption = node( 'label', label( key ) ); fieldCaption.htmlFor = fieldChoice.id;
    var noField = node( 'option', __( 'Choose a field', 'portalcove' ) ); noField.value = ''; fieldChoice.appendChild( noField );
    definition.payload.schema.fields.filter( function ( item ) { return fieldTypes.indexOf( item.type ) !== -1; } ).forEach( function ( item ) { var option = node( 'option', item.label ); option.value = item.id; fieldChoice.appendChild( option ); } );
    fieldChoice.value = value === null ? '' : value; fieldChoice.addEventListener( 'change', function () { set( fieldChoice.value || null ); changed(); } ); holder.appendChild( fieldCaption ); holder.appendChild( fieldChoice ); return;
   }
   if ( variants ) {
    var index = variants.findIndex( function ( variant ) { return matches( value, variant ); } ); if ( index < 0 ) { index = 0; }
    var select = node( 'select' ); select.setAttribute( 'aria-label', label( key ) ); variants.forEach( function ( variant, i ) { var option = node( 'option', titleVariant( variant, i ) ); option.value = i; select.appendChild( option ); } ); select.value = index; holder.appendChild( node( 'span', label( key ), 'pcov-builder-property-title' ) ); holder.appendChild( select ); var body = node( 'div' ); holder.appendChild( body );
    var drawVariant = function () { body.replaceChildren(); if ( resolve( variants[ index ] ).type !== 'null' ) { renderValue( body, variants[ index ], value, set, key, path, field ); } };
    select.addEventListener( 'change', function () { index = Number( select.value ); value = empty( variants[ index ] ); if ( key === 'default' && field && value && value.source === 'literal' ) { value.value = empty( defaultShape( field ) ); } set( value ); changed(); drawVariant(); } ); drawVariant(); return;
   }
   if ( schema.type === 'null' ) { holder.appendChild( node( 'p', __( 'Not set', 'portalcove' ) ) ); return; }
   if ( key === 'success_redirect_page_id' ) {
    var pages = node( 'select' ); pages.setAttribute( 'aria-label', __( 'Success redirect page', 'portalcove' ) ); var notSet = node( 'option', __( 'Choose a published page', 'portalcove' ) ); notSet.value = '0'; pages.appendChild( notSet ); ( config.pages || [] ).forEach( function ( page ) { var option = node( 'option', page.label ); option.value = String( page.id ); pages.appendChild( option ); } ); pages.value = String( value ); pages.addEventListener( 'change', function () { set( Number( pages.value ) ); changed(); } ); holder.appendChild( node( 'span', __( 'Success redirect page', 'portalcove' ) ) ); holder.appendChild( pages ); return;
   }
   if ( key === 'name' && path.indexOf( '.layout.icon.name' ) !== -1 ) {
    var search = node( 'input' ); search.type = 'search'; search.setAttribute( 'aria-label', __( 'Find an icon', 'portalcove' ) ); var icons = node( 'select' ); icons.setAttribute( 'aria-label', __( 'Field icon', 'portalcove' ) );
    var currentIcon = value; var drawIcons = function () { icons.replaceChildren(); [ '' ].concat( metadata.icon_names || [] ).filter( function ( name ) { return name === currentIcon || name.indexOf( search.value.toLowerCase() ) !== -1; } ).forEach( function ( name ) { var option = node( 'option', name || __( 'No icon', 'portalcove' ) ); option.value = name; icons.appendChild( option ); } ); icons.value = currentIcon; };
    search.addEventListener( 'input', drawIcons ); icons.addEventListener( 'change', function () { currentIcon = icons.value; set( currentIcon ); changed(); } ); holder.appendChild( node( 'span', __( 'Field icon', 'portalcove' ) ) ); holder.appendChild( search ); holder.appendChild( icons ); drawIcons(); return;
   }
   if ( key === 'field_id' || key === 'confirm_field' ) {
    var choices = node( 'select' ); var missing = node( 'option', __( 'Choose field', 'portalcove' ) ); missing.value = ''; choices.appendChild( missing );
    var appendChoices = function ( fields ) { fields.forEach( function ( item ) { var option = node( 'option', item.label + ' · ' + item.id ); option.value = item.id; choices.appendChild( option ); var opts = item.options[ item.type ]; ( opts.children || opts.columns || [] ).forEach( function ( child ) { appendChoices( [ child ] ); } ); } ); };
    appendChoices( definition.payload.schema.fields ); choices.value = value; choices.setAttribute( 'aria-label', label( key ) ); choices.addEventListener( 'change', function () { set( choices.value ); changed(); } ); holder.appendChild( node( 'span', label( key ) ) ); holder.appendChild( choices ); return;
   }
   if ( schema.type === 'object' && key === 'values' && field && [ 'repeat', 'table' ].indexOf( field.type ) !== -1 ) {
    var rowFields = field.options[ field.type ][ field.type === 'repeat' ? 'children' : 'columns' ] || []; var rowGroup = node( 'fieldset' ); rowGroup.appendChild( node( 'legend', __( 'Row values', 'portalcove' ) ) ); holder.appendChild( rowGroup );
    rowFields.forEach( function ( child ) { var enabled = node( 'input' ); enabled.type = 'checkbox'; enabled.checked = own( value, child.id ); var caption = node( 'label' ); caption.appendChild( enabled ); caption.appendChild( document.createTextNode( ' ' + child.label ) ); rowGroup.appendChild( caption ); var body = node( 'div' ); rowGroup.appendChild( body ); function drawRow() { body.replaceChildren(); if ( own( value, child.id ) ) { renderValue( body, defaultShape( child ), value[ child.id ], function ( next ) { value[ child.id ] = next; }, child.label, path + '.' + child.id, child ); } } enabled.addEventListener( 'change', function () { if ( enabled.checked ) { value[ child.id ] = empty( defaultShape( child ) ); } else { delete value[ child.id ]; } changed(); drawRow(); } ); drawRow(); } ); return;
   }
   if ( schema.type === 'object' ) {
    var group = node( 'fieldset' ); group.appendChild( node( 'legend', schema.title || label( key ) ) ); holder.appendChild( group ); var properties = schema.properties || {};
    Object.keys( properties ).forEach( function ( property ) {
     if ( ( key === 'field' || key === 'child' ) && ( property === 'id' || property === 'type' || property === 'options' ) ) { return; }
     var required = ( schema.required || [] ).indexOf( property ) !== -1; var row = node( 'div', undefined, 'pcov-builder-property-row' ); group.appendChild( row );
     if ( ! required && typeof properties[ property ].default === 'boolean' && ( path === 'workflow' || path.indexOf( 'workflow.' ) === 0 ) ) {
      var booleanShape = properties[ property ];
      var drawBoolean = function () {
       row.replaceChildren(); primitive( row, booleanShape, own( value, property ) ? value[ property ] : booleanShape.default, function ( next ) { value[ property ] = next; workflowReset( path, property, false ); }, property );
       var resetBoolean = button( __( 'Use default', 'portalcove' ), function () { delete value[ property ]; workflowReset( path, property, true ); changed(); drawBoolean(); row.querySelector( 'button' ).focus(); } );
       resetBoolean.setAttribute( 'aria-label', __( 'Use default', 'portalcove' ) + ': ' + ( booleanShape.title || label( property ) ) ); row.appendChild( resetBoolean );
       row.appendChild( node( 'p', booleanShape.default ? __( 'Default: on', 'portalcove' ) : __( 'Default: off', 'portalcove' ) ) );
      }; drawBoolean(); return;
     }
     if ( ! required ) {
      var toggle = node( 'input' ); toggle.type = 'checkbox'; toggle.checked = own( value, property ); var toggleLabel = node( 'label' ); toggleLabel.appendChild( toggle ); toggleLabel.appendChild( document.createTextNode( ' ' + ( properties[ property ].title || label( property ) ) ) ); row.appendChild( toggleLabel ); var content = node( 'div' ); row.appendChild( content );
      var drawOptional = function () { content.replaceChildren(); if ( own( value, property ) ) { propertyEditor( content, properties[ property ], value, property, path + '.' + property, field ); } };
      toggle.addEventListener( 'change', function () { workflowReset( path, property, ! toggle.checked ); if ( toggle.checked ) { value[ property ] = empty( properties[ property ] ); } else { delete value[ property ]; } changed(); drawOptional(); } ); drawOptional();
     } else { propertyEditor( row, properties[ property ], value, property, path + '.' + property, field ); }
    } ); return;
   }
   if ( schema.type === 'array' ) { arrayEditor( holder, schema, value, set, key, path, field ); return; }
   if ( ! schema.type && ! schema.enum && key === 'value' && field ) {
    schema = { type: [ 'checkbox', 'terms' ].indexOf( field.type ) !== -1 ? 'boolean' : [ 'rating', 'pricing_quantity' ].indexOf( field.type ) !== -1 ? 'integer' : 'string' };
   }
   primitive( holder, schema, value, set, key );
  }
  function arrayEditor( holder, schema, values, set, key, path, field ) {
   values = Array.isArray( values ) ? values : []; holder.appendChild( node( 'h4', label( key ) ) );
   var list = node( 'div', undefined, 'pcov-builder-array' ); holder.appendChild( list );
   var category = schema.items.$ref === '#/$defs/node' ? 'layout_nodes' : path;
   function nestedContainer( value, target ) { if ( value === target ) { return true; } if ( ! value || typeof value !== 'object' ) { return false; } return Object.keys( value ).some( function ( property ) { return nestedContainer( value[ property ], target ); } ); }
   function transfer( index ) { if ( ! drag || drag.category !== category || nestedContainer( drag.values[ drag.index ], values ) ) { return false; } var item = drag.values.splice( drag.index, 1 )[ 0 ]; values.splice( index, 0, item ); drag = null; set( values ); changed(); renderDesign(); return true; }
   list.addEventListener( 'dragover', function ( event ) { if ( drag && drag.category === category ) { event.preventDefault(); event.stopPropagation(); } } );
   list.addEventListener( 'drop', function ( event ) { if ( drag && drag.category === category ) { event.preventDefault(); event.stopPropagation(); transfer( values.length ); } } );
   function draw() {
    list.replaceChildren(); values.forEach( function ( value, index ) {
     var card = node( 'details', undefined, 'pcov-builder-array-card' ); card.open = true; var summary = node( 'summary', String( index + 1 ) + ' · ' + ( value && ( value.label || value.kind || value.id ) || label( key ) ) ); card.appendChild( summary ); var controls = node( 'div', undefined, 'pcov-builder-actions' ); card.appendChild( controls );
     controls.appendChild( button( __( 'Move up', 'portalcove' ), function () { if ( index > 0 ) { values.splice( index - 1, 0, values.splice( index, 1 )[ 0 ] ); changed(); draw(); } } ) );
     controls.appendChild( button( __( 'Move down', 'portalcove' ), function () { if ( index < values.length - 1 ) { values.splice( index + 1, 0, values.splice( index, 1 )[ 0 ] ); changed(); draw(); } } ) );
     controls.appendChild( button( __( 'Remove', 'portalcove' ), function () { if ( window.confirm( __( 'Remove this item? References may need updating before the form can be saved.', 'portalcove' ) ) ) { values.splice( index, 1 ); changed(); draw(); } } ) );
     card.draggable = true; card.addEventListener( 'dragstart', function ( event ) { if ( event.target !== card ) { return; } drag = { values: values, index: index, kind: key, category: category }; event.dataTransfer.setData( 'text/plain', path ); event.stopPropagation(); } );
     card.addEventListener( 'dragover', function ( event ) { if ( drag && drag.category === category ) { event.preventDefault(); event.stopPropagation(); } } );
     card.addEventListener( 'drop', function ( event ) { if ( drag && drag.category === category ) { event.preventDefault(); event.stopPropagation(); transfer( index ); } } );
     if ( key === 'children' && schema.items.$ref === '#/$defs/field' || key === 'columns' && schema.items.$ref === '#/$defs/field' ) { fieldEditor( card, value, path + '.' + index, true ); }
     else { renderValue( card, schema.items, value, function ( next ) { values[ index ] = next; }, key === 'children' ? 'layout' : 'item', path + '.' + index, field ); }
     list.appendChild( card );
    } );
   }
   draw();
   holder.appendChild( button( __( 'Add item', 'portalcove' ), function () { if ( values.length >= ( schema.maxItems || 500 ) ) { message( __( 'This list has reached its allowed size.', 'portalcove' ), true ); return; } var value = schema.items.$ref === '#/$defs/field' ? createField( 'text' ) : empty( schema.items ); if ( value && typeof value === 'object' && own( value, 'id' ) ) { value.id = uid( 'layout_' ); } if ( key === 'steps' ) { value.id = uid( 'step_' ); value.label = __( 'New step', 'portalcove' ); } values.push( value ); set( values ); changed(); draw(); } ) );
   if ( key === 'columns' && schema.items.properties && schema.items.properties.width ) {
    [ 2, 3, 4 ].forEach( function ( count ) { holder.appendChild( button( String( count ) + ' ' + __( 'columns', 'portalcove' ), function () { var children = []; values.forEach( function ( column ) { children = children.concat( column.children ); } ); values.splice( 0, values.length ); for ( var i = 0; i < count; i += 1 ) { values.push( { width: count === 3 ? 33 : 100 / count, children: i === 0 ? children : [] } ); } set( values ); changed(); draw(); } ) ); } );
   }
   if ( key === 'choices' ) {
    var bulk = node( 'textarea' ); bulk.placeholder = __( 'One choice per line: value | label', 'portalcove' ); bulk.setAttribute( 'aria-label', __( 'Bulk choices', 'portalcove' ) ); holder.appendChild( bulk );
    holder.appendChild( button( __( 'Append choices', 'portalcove' ), function () { var additions = bulk.value.split( /\r?\n/ ).filter( function ( line ) { return line.trim() !== ''; } ).map( function ( line ) { var split = line.indexOf( '|' ); return { value: ( split < 0 ? line : line.slice( 0, split ) ).trim(), label: ( split < 0 ? line : line.slice( split + 1 ) ).trim() }; } ); var seen = values.map( function ( item ) { return item.value; } ); if ( values.length + additions.length > ( schema.maxItems || 2000 ) || additions.some( function ( item ) { if ( ! item.value || seen.indexOf( item.value ) !== -1 ) { return true; } seen.push( item.value ); return false; } ) ) { message( __( 'Use unique nonempty choice values within the allowed count.', 'portalcove' ), true ); return; } additions.forEach( function ( item ) { values.push( item ); } ); set( values ); bulk.value = ''; changed(); draw(); } ) );
   }
  }
  function fieldEditor( parent, field, path, child ) {
   var type = node( 'select' ); Object.keys( metadata.typeOptions.properties ).forEach( function ( key ) { if ( child && [ 'repeat', 'table', 'password', 'captcha', 'math_captcha', 'pricing_total' ].indexOf( key ) !== -1 ) { return; } var option = node( 'option', label( key ) ); option.value = key; type.appendChild( option ); } ); type.value = field.type; type.setAttribute( 'aria-label', __( 'Control type', 'portalcove' ) ); parent.appendChild( type );
   var body = node( 'div' ); parent.appendChild( body );
   function draw() { body.replaceChildren(); renderValue( body, metadata.field, field, function () {}, 'field', path, field ); renderValue( body, metadata.typeOptions.properties[ field.type ], field.options[ field.type ], function ( next ) { field.options[ field.type ] = next; }, 'options', path + '.options.' + field.type, field ); }
   type.addEventListener( 'change', function () { changeType( field, type.value, metadata ); changed(); draw(); message( __( 'Type changed. Common settings and previous type options are retained. Review defaults, bindings and conditions before saving.', 'portalcove' ) ); } ); draw();
  }
  function findField( id ) { var result = null; function walk( fields ) { fields.forEach( function ( item ) { if ( item.id === id ) { result = item; } var options = item.options[ item.type ] || {}; walk( options.children || options.columns || [] ); } ); } walk( definition.payload.schema.fields ); return result; }
  function allKeys() { var keys = []; function walk( fields ) { fields.forEach( function ( field ) { keys.push( field.key ); Object.keys( field.options ).forEach( function ( type ) { var opts = field.options[ type ]; walk( opts.children || opts.columns || [] ); } ); } ); } walk( definition.payload.schema.fields ); return keys; }
  function removeReferences( nodes, id ) { for ( var i = nodes.length - 1; i >= 0; i -= 1 ) { var item = nodes[ i ]; if ( item.kind === 'field' && item.field_id === id ) { nodes.splice( i, 1 ); } else if ( item.kind === 'section' ) { removeReferences( item.children, id ); } else if ( item.kind === 'columns' ) { for ( var columnIndex = 0; columnIndex < item.columns.length; columnIndex += 1 ) { removeReferences( item.columns[ columnIndex ].children, id ); } } } }
  function referenceLocation( id ) { var result = null; function visit( nodes ) { nodes.forEach( function ( item, index ) { if ( item.kind === 'field' && item.field_id === id ) { result = { nodes: nodes, index: index }; } else if ( item.kind === 'section' ) { visit( item.children ); } else if ( item.kind === 'columns' ) { item.columns.forEach( function ( column ) { visit( column.children ); } ); } } ); } definition.payload.schema.steps.forEach( function ( step ) { visit( step.children ); } ); return result; }
  function moveField( fields, index, destination ) { if ( destination < 0 || destination >= fields.length ) { return; } var targetId = fields[ destination ].id; var source = referenceLocation( fields[ index ].id ); var reference = source ? source.nodes.splice( source.index, 1 )[ 0 ] : null; var target = referenceLocation( targetId ); if ( reference && target ) { target.nodes.splice( target.index + ( destination > index ? 1 : 0 ), 0, reference ); } else if ( reference && source ) { source.nodes.splice( source.index, 0, reference ); } fields.splice( destination, 0, fields.splice( index, 1 )[ 0 ] ); changed(); renderDesign(); }
  function filterFields() { var search = root.querySelector( '[data-pcov-builder-field-search]' ); var query = search ? search.value.toLowerCase() : ''; fieldsRoot.querySelectorAll( '[data-pcov-field-id]' ).forEach( function ( card ) { var field = findField( card.getAttribute( 'data-pcov-field-id' ) ); card.hidden = !! query && ( field.label + ' ' + field.key + ' ' + label( field.type ) ).toLowerCase().indexOf( query ) === -1; } ); }
  function renderFields() {
   fieldsRoot.replaceChildren(); definition.payload.schema.fields.forEach( function ( field, index, fields ) {
    var card = node( 'details', undefined, 'pcov-builder-field-card' ); card.open = ! collapsed[ field.id ]; card.setAttribute( 'data-pcov-field-id', field.id ); var summary = node( 'summary', field.label + ' · ' + label( field.type ) ); card.appendChild( summary ); card.addEventListener( 'toggle', function () { collapsed[ field.id ] = ! card.open; } ); var controls = node( 'div', undefined, 'pcov-builder-actions' ); card.appendChild( controls );
    function move( destination ) { moveField( fields, index, destination ); }
    controls.appendChild( button( __( 'Move up', 'portalcove' ), function () { move( index - 1 ); } ) ); controls.appendChild( button( __( 'Move down', 'portalcove' ), function () { move( index + 1 ); } ) );
    controls.appendChild( button( __( 'Duplicate field', 'portalcove' ), function () { var duplicate = cloneField( field, allKeys() ); fields.splice( index + 1, 0, duplicate ); var location = referenceLocation( field.id ); if ( location ) { location.nodes.splice( location.index + 1, 0, { kind: 'field', field_id: duplicate.id } ); } else { definition.payload.schema.steps[ 0 ].children.push( { kind: 'field', field_id: duplicate.id } ); } changed(); renderDesign(); message( __( 'Field duplicated with a unique key. Review its binding; native scalar bindings cannot be written by two fields.', 'portalcove' ) ); } ) );
    controls.appendChild( button( __( 'Remove field', 'portalcove' ), function () { if ( window.confirm( __( 'Remove this field from the design? Existing submitted content is retained.', 'portalcove' ) ) ) { fields.splice( index, 1 ); definition.payload.schema.steps.forEach( function ( step ) { removeReferences( step.children, field.id ); } ); changed(); renderDesign(); } } ) );
    card.draggable = true; card.addEventListener( 'dragstart', function ( event ) { if ( event.target === card ) { drag = { values: fields, index: index }; event.dataTransfer.setData( 'text/plain', field.id ); } } ); card.addEventListener( 'dragover', function ( event ) { if ( drag && drag.values === fields ) { event.preventDefault(); } } ); card.addEventListener( 'drop', function ( event ) { if ( drag && drag.values === fields ) { event.preventDefault(); var sourceIndex = drag.index; drag = null; moveField( fields, sourceIndex, index ); } } );
    fieldEditor( card, field, 'fields.' + index, false ); fieldsRoot.appendChild( card );
   } ); filterFields();
  }
  function renderDesign() { renderFields(); layoutRoot.replaceChildren(); renderValue( layoutRoot, metadata.form.properties.steps, definition.payload.schema.steps, function ( next ) { definition.payload.schema.steps = next; }, 'steps', 'steps', null ); }
  function renderSettings() {
   settingsRoot.replaceChildren(); var payload = definition.payload;
   [ 'name', 'alias', 'description' ].forEach( function ( key ) { propertyEditor( settingsRoot, { type: 'string', maxLength: key === 'description' ? 8192 : key === 'alias' ? 64 : 255 }, payload, key, key, null ); } );
   propertyEditor( settingsRoot, { enum: [ 'draft', 'enabled', 'disabled' ] }, definition, 'state', 'state', null );
   renderValue( settingsRoot, { type: 'object', required: [ 'kind', 'type' ], properties: { kind: { enum: [ 'post', 'user', 'term' ] }, type: { anyOf: [ { type: 'string', maxLength: 64 }, { type: 'null' } ] } } }, payload.target, function ( next ) { payload.target = next; }, 'target', 'target', null );
   renderValue( settingsRoot, metadata.form.properties.ui, payload.schema.ui, function ( next ) { payload.schema.ui = next; }, 'ui', 'ui', null );
   settingsRoot.appendChild( node( 'p', __( 'Form restrictions only narrow current permissions. Choose permitted status changes explicitly; allowed submission statuses do not grant permission. Unchecking a saved option restores its default. Posting prices use exact whole minor currency units, for example 100 means 1.00 in a two-decimal currency.', 'portalcove' ) ) );
   renderValue( settingsRoot, metadata.workflow, payload.workflow, function ( next ) { payload.workflow = next; }, 'workflow', 'workflow', null );
  }
  function previewField( field, container ) {
   var box = node( 'div', undefined, 'pcov-builder-sample pcov-builder-width-' + field.layout.width ); var caption = node( 'label', field.label + ( field.required ? ' *' : '' ) ); var input; var options = field.options[ field.type ] || {}; var choices = options.choices || [];
   if ( [ 'repeat', 'table' ].indexOf( field.type ) !== -1 ) { box.appendChild( node( 'h4', field.label ) ); ( options.children || options.columns || [] ).forEach( function ( child ) { previewField( child, box ); } ); container.appendChild( box ); return; }
   if ( [ 'select', 'multiselect', 'pricing_choice', 'country' ].indexOf( field.type ) !== -1 ) { input = node( 'select' ); input.multiple = field.type === 'multiselect' || options.selection === 'multiple'; input.appendChild( node( 'option', options.placeholder || __( 'Choose an option', 'portalcove' ) ) ); ( field.type === 'pricing_choice' ? options.price_options || [] : choices ).forEach( function ( choice ) { var option = node( 'option', choice.label ); option.value = choice.value === undefined ? choice.id : choice.value; input.appendChild( option ); } ); }
   else if ( [ 'radio', 'checkbox_group' ].indexOf( field.type ) !== -1 ) { input = node( 'fieldset' ); choices.forEach( function ( choice ) { var item = node( 'input' ); item.type = field.type === 'radio' ? 'radio' : 'checkbox'; item.name = 'pcov_sample_' + field.id; item.value = choice.value; var choiceLabel = node( 'label' ); choiceLabel.appendChild( item ); choiceLabel.appendChild( document.createTextNode( choice.label ) ); input.appendChild( choiceLabel ); } ); }
   else if ( [ 'textarea', 'rich_text', 'teeny', 'address' ].indexOf( field.type ) !== -1 ) { input = node( 'textarea' ); input.rows = options.rows || 3; }
   else if ( [ 'media', 'file', 'image', 'audio', 'video', 'avatar', 'profile_photo', 'cover_photo', 'signature', 'captcha', 'math_captcha', 'qr', 'map', 'embed', 'pricing_total', 'hidden' ].indexOf( field.type ) !== -1 ) { input = node( 'p', __( 'Read-only design sample:', 'portalcove' ) + ' ' + label( field.type ), 'pcov-builder-sample-static' ); }
   else { input = node( 'input' ); input.type = [ 'email', 'url', 'password', 'number', 'range', 'date', 'time', 'color', 'checkbox' ].indexOf( field.type ) !== -1 ? field.type : field.type === 'terms' ? 'checkbox' : field.type === 'date_of_birth' ? 'date' : 'text'; }
   input.id = uid( 'pcov_sample_' ); caption.htmlFor = input.id; input.setAttribute( 'aria-label', field.label ); if ( field.layout.icon.enabled && ( metadata.icon_names || [] ).indexOf( field.layout.icon.name ) !== -1 ) { var icon = node( 'span', '', 'dashicons ' + field.layout.icon.name ); icon.setAttribute( 'aria-hidden', 'true' ); if ( field.layout.icon.position === 'after' ) { caption.appendChild( icon ); } else { caption.insertBefore( icon, caption.firstChild ); } } box.appendChild( caption ); box.setAttribute( 'data-pcov-preview-field', field.id );
   if ( input.tagName === 'INPUT' || input.tagName === 'TEXTAREA' || input.tagName === 'SELECT' ) { if ( field.type !== 'password' ) { var value = own( sampleValues, field.id ) ? sampleValues[ field.id ] : field.default.source === 'literal' ? field.default.value : ''; if ( input.type === 'checkbox' ) { input.checked = value === true; } else if ( typeof value === 'string' || typeof value === 'number' ) { input.value = value; } } input.placeholder = options.placeholder || ''; input.addEventListener( 'input', function () { if ( field.type !== 'password' ) { sampleValues[ field.id ] = input.type === 'checkbox' ? input.checked : input.value; } } ); }
   box.appendChild( input ); if ( field.help ) { box.appendChild( node( 'p', field.help, 'pcov-builder-sample-help' ) ); } container.appendChild( box );
  }
  function renderPreview() {
   previewRoot.replaceChildren(); var fieldMap = {}; definition.payload.schema.fields.forEach( function ( field ) { fieldMap[ field.id ] = field; } );
   function nodes( items, parent ) { items.forEach( function ( item ) { if ( item.kind === 'field' && fieldMap[ item.field_id ] ) { previewField( fieldMap[ item.field_id ], parent ); } else if ( item.kind === 'section' ) { var section = node( 'fieldset' ); section.appendChild( node( 'legend', item.label ) ); if ( item.description ) { section.appendChild( node( 'p', item.description ) ); } nodes( item.children, section ); parent.appendChild( section ); } else if ( item.kind === 'columns' ) { var columns = node( 'div', undefined, 'pcov-builder-sample-columns' ); item.columns.forEach( function ( col ) { var column = node( 'div', undefined, 'pcov-builder-width-' + col.width ); nodes( col.children, column ); columns.appendChild( column ); } ); parent.appendChild( columns ); } else { parent.appendChild( node( 'p', item.kind === 'label' ? item.text : item.kind === 'html' ? item.html : __( 'Registered layout content does not run in this preview.', 'portalcove' ) ) ); } } ); }
   definition.payload.schema.steps.forEach( function ( step ) { var section = node( 'section' ); section.appendChild( node( 'h3', step.label ) ); nodes( step.children, section ); previewRoot.appendChild( section ); } ); markup.value = previewRoot.innerHTML;
  }
  function tab( name ) { activeTab = name; root.querySelectorAll( '[data-pcov-builder-tab]' ).forEach( function ( item ) { item.setAttribute( 'aria-pressed', String( item.getAttribute( 'data-pcov-builder-tab' ) === name ) ); } ); root.querySelectorAll( '[data-pcov-builder-panel]' ).forEach( function ( item ) { item.hidden = item.getAttribute( 'data-pcov-builder-panel' ) !== name; } ); if ( name === 'preview' ) { renderPreview(); } }
  function valid() { var invalid = Array.from( root.querySelectorAll( '[data-pcov-builder-panel="design"] input,[data-pcov-builder-panel="design"] textarea,[data-pcov-builder-panel="settings"] input,[data-pcov-builder-panel="settings"] textarea' ) ).find( function ( input ) { return ! input.checkValidity(); } ); if ( invalid ) { var panel = invalid.closest( '[data-pcov-builder-panel]' ); tab( panel.getAttribute( 'data-pcov-builder-panel' ) ); var parent = invalid.parentElement; while ( parent && parent !== root ) { if ( parent.tagName === 'DETAILS' ) { parent.open = true; parent.hidden = false; } parent = parent.parentElement; } invalid.focus(); invalid.reportValidity(); return false; } return true; }
  function post( action, input ) {
   var url; try { url = new URL( config.actions[ action ], window.location.href ); if ( url.origin !== window.location.origin || ! /^https?:$/.test( url.protocol ) || ! config.actions[ action ] ) { throw new Error(); } } catch ( error ) { return window.Promise.reject( new Error( __( 'This save connection is not available. Your draft remains open.', 'portalcove' ) ) ); }
   return window.fetch( url.href, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': config.nonce }, body: JSON.stringify( input ) } ).then( function ( response ) { return response.json().then( function ( data ) { if ( ! response.ok ) { var error = new Error( response.status === 409 ? __( 'The saved form changed. Your draft is retained. Copy or review it before reloading; nothing was overwritten.', 'portalcove' ) : data.message || __( 'The form was not saved. Your draft remains open.', 'portalcove' ) ); error.status = response.status; throw error; } return data.data && data.data.kind ? data.data : data; } ); } );
  }
  function saveForm() {
   if ( saving || ! valid() ) { return; } saving = true; var generation = changedAt; var candidate = copy( definition ); message( __( 'Saving form…', 'portalcove' ) );
   post( 'save', { id: candidate.id, expected_revision: candidate.revision, state: candidate.state, payload: candidate.payload } ).then( function ( result ) { if ( ! result || result.kind !== 'form' || ! Number.isSafeInteger( result.id ) || ! Number.isSafeInteger( result.revision ) || result.revision < 1 || result.schema_version !== 1 || ! result.payload || candidate.id !== null && result.id !== candidate.id ) { throw new Error( __( 'The save result could not be confirmed. Your draft remains open; check the saved revision before retrying.', 'portalcove' ) ); } saved = copy( result ); definition.id = result.id; definition.revision = result.revision; if ( changedAt === generation ) { definition = copy( result ); dirty = false; root.removeAttribute( 'data-pcov-dirty' ); renderDesign(); renderSettings(); if ( activeTab === 'preview' ) { renderPreview(); } } updateRevision(); message( dirty ? __( 'Submitted changes saved. Newer unsaved edits remain in this screen.', 'portalcove' ) : __( 'Form saved.', 'portalcove' ) ); } ).catch( function ( error ) { message( error.message, true ); } ).finally( function () { saving = false; } );
  }
  function updateRevision() { var starters = root.querySelector( '[data-pcov-builder-starters]' ); if ( starters ) { starters.hidden = definition.id !== null; } root.querySelector( '[data-pcov-builder-revision]' ).textContent = definition.id === null ? __( 'Unsaved draft', 'portalcove' ) : __( 'Revision', 'portalcove' ) + ' ' + definition.revision; }
  function addField( type ) { if ( definition.payload.schema.fields.length >= 500 ) { message( __( 'This form has reached its field limit.', 'portalcove' ), true ); return; } var field = createField( type ); field.label = label( type ); definition.payload.schema.fields.push( field ); definition.payload.schema.steps[ 0 ].children.push( { kind: 'field', field_id: field.id } ); changed(); renderDesign(); }
  function useStarter() { if ( definition.id !== null ) { return; } if ( dirty && ! window.confirm( __( 'Replace this unsaved design with the selected starting example?', 'portalcove' ) ) ) { return; } var kind = root.querySelector( '[data-pcov-builder-starter]' ).value; var fields = [];
   function add( type, title, binding ) { var field = createField( type ); field.label = title; field.key = binding; field.binding = { kind: kind === 'content' ? 'post_core' : kind === 'term' ? 'term_core' : 'user_core', key: binding }; field.required = [ 'post_title', 'user_login', 'user_email', 'user_pass', 'name' ].indexOf( binding ) !== -1; fields.push( field ); }
   if ( kind === 'content' ) { add( 'text', __( 'Title', 'portalcove' ), 'post_title' ); add( 'rich_text', __( 'Content', 'portalcove' ), 'post_content' ); } else if ( kind === 'registration' ) { add( 'text', __( 'Username', 'portalcove' ), 'user_login' ); add( 'email', __( 'Email', 'portalcove' ), 'user_email' ); add( 'password', __( 'Password', 'portalcove' ), 'user_pass' ); } else if ( kind === 'profile' ) { add( 'text', __( 'Display name', 'portalcove' ), 'display_name' ); add( 'email', __( 'Email', 'portalcove' ), 'user_email' ); } else { add( 'text', __( 'Name', 'portalcove' ), 'name' ); add( 'text', __( 'Slug', 'portalcove' ), 'slug' ); add( 'textarea', __( 'Description', 'portalcove' ), 'description' ); }
   definition.payload.target = { kind: kind === 'content' ? 'post' : kind === 'term' ? 'term' : 'user', type: kind === 'content' ? 'post' : kind === 'term' ? 'category' : null }; definition.payload.workflow.validation_operation = kind === 'registration' ? 'pcov_account_register' : kind === 'profile' ? 'pcov_profile_edit' : kind === 'term' ? 'pcov_term_create' : 'pcov_content_create'; definition.payload.schema.fields = fields; definition.payload.schema.steps = [ { id: 'step_main', label: __( 'Details', 'portalcove' ), condition: null, children: fields.map( function ( field ) { return { kind: 'field', field_id: field.id }; } ) } ]; changed(); renderDesign(); renderSettings(); message( __( 'Starting example loaded as an unsaved draft. Review access, bindings and settings before enabling it.', 'portalcove' ) );
  }
  var fieldSearch = root.querySelector( '[data-pcov-builder-field-search]' ); if ( fieldSearch ) { fieldSearch.addEventListener( 'input', filterFields ); }
  var palette = root.querySelector( '[data-pcov-builder-palette]' ); Object.keys( metadata.typeOptions.properties ).forEach( function ( type ) { var item = button( label( type ), function () { addField( type ); } ); item.setAttribute( 'data-pcov-control', type ); palette.appendChild( item ); } );
  root.querySelector( '[data-pcov-builder-search]' ).addEventListener( 'input', function ( event ) { var query = event.target.value.toLowerCase(); palette.querySelectorAll( 'button' ).forEach( function ( item ) { item.hidden = item.textContent.toLowerCase().indexOf( query ) === -1; } ); } );
  root.querySelectorAll( '[data-pcov-builder-tab]' ).forEach( function ( item ) { item.addEventListener( 'click', function () { tab( item.getAttribute( 'data-pcov-builder-tab' ) ); } ); } );
  root.querySelector( '[data-pcov-builder-device]' ).addEventListener( 'change', function ( event ) { previewRoot.className = 'pcov-builder-preview pcov-builder-preview-' + event.target.value; } );
  root.querySelectorAll( '[data-pcov-builder-action]' ).forEach( function ( item ) { item.addEventListener( 'click', function () { var action = item.getAttribute( 'data-pcov-builder-action' ); if ( action === 'save' ) { saveForm(); } else if ( action === 'starter' ) { useStarter(); } else if ( action === 'collapse' || action === 'expand' ) { fieldsRoot.querySelectorAll( 'details' ).forEach( function ( detail ) { detail.open = action === 'expand'; } ); } else if ( action === 'reset-preview' ) { sampleValues = {}; renderPreview(); } else if ( action === 'reset-draft' ) { if ( ! dirty || window.confirm( __( 'Discard unsaved design changes and restore the last saved form? Submitted content is unaffected.', 'portalcove' ) ) ) { definition = copy( saved ); changedAt += 1; dirty = false; root.removeAttribute( 'data-pcov-dirty' ); renderDesign(); renderSettings(); renderPreview(); updateRevision(); } } else if ( action === 'copy' ) { markup.value = previewRoot.innerHTML; if ( window.navigator.clipboard && window.isSecureContext ) { window.navigator.clipboard.writeText( markup.value ).then( function () { message( __( 'Preview markup copied.', 'portalcove' ) ); } ).catch( function () { markup.closest( 'details' ).open = true; markup.focus(); markup.select(); message( __( 'Copy the selected preview markup.', 'portalcove' ) ); } ); } else { markup.closest( 'details' ).open = true; markup.focus(); markup.select(); message( __( 'Copy the selected preview markup.', 'portalcove' ) ); } } else if ( action === 'clone-form' ) { if ( definition.id === null || dirty ) { message( __( 'Save this form before duplicating its current saved revision.', 'portalcove' ), true ); return; } if ( saving ) { return; } saving = true; post( 'clone', { id: definition.id, expected_revision: definition.revision } ).then( function ( result ) { if ( ! result || result.kind !== 'form' || result.id === definition.id || result.state !== 'draft' ) { throw new Error( __( 'The duplicated form could not be confirmed.', 'portalcove' ) ); } definition = copy( result ); saved = copy( result ); renderDesign(); renderSettings(); updateRevision(); message( __( 'Independent draft form created.', 'portalcove' ) ); } ).catch( function ( error ) { message( error.message, true ); } ).finally( function () { saving = false; } ); } } ); } );
  root.addEventListener( 'keydown', function ( event ) { if ( ( event.ctrlKey || event.metaKey ) && event.key.toLowerCase() === 's' && ! event.altKey && ! event.isComposing ) { event.preventDefault(); saveForm(); } } );
  root.addEventListener( 'submit', function ( event ) { event.preventDefault(); } );
  window.addEventListener( 'beforeunload', function ( event ) { if ( dirty ) { event.preventDefault(); event.returnValue = ''; } } );
  root.addEventListener( 'pcov:builder-generated', function ( event ) { if ( ! event.detail || ! event.detail.schema || ! window.confirm( __( 'Replace this draft design with the reviewed generated schema? Nothing is saved until Save form.', 'portalcove' ) ) ) { return; } var previousSchema = definition.payload.schema; try { var candidateSchema = copy( event.detail.schema ); if ( JSON.stringify( candidateSchema ).length > 2097152 || ! Array.isArray( candidateSchema.fields ) || candidateSchema.fields.length > 500 || ! Array.isArray( candidateSchema.steps ) || candidateSchema.steps.length < 1 || candidateSchema.steps.length > 32 || ! candidateSchema.ui ) { throw new Error(); } definition.payload.schema = candidateSchema; renderDesign(); renderSettings(); changed(); message( __( 'Generated design loaded for review. Prompt editing ends here; review fields, bindings and settings before saving.', 'portalcove' ) ); } catch ( error ) { definition.payload.schema = previousSchema; renderDesign(); renderSettings(); message( __( 'The generated design could not be opened. Your accepted draft is retained.', 'portalcove' ), true ); } } );
  root.pcovBuilder = { pcov_snapshot: function () { return copy( definition ); }, pcov_save: saveForm, pcov_preview: renderPreview }; renderDesign(); renderSettings(); updateRevision();
 }
 window.pcovFormBuilder = { pcov_create_field: createField, pcov_clone_field: cloneField, pcov_change_type: changeType, pcov_initialise: initialise };
 document.querySelectorAll( '[data-pcov-builder]' ).forEach( initialise );
}() );
