/* Academy Manager — admin screens inside WP admin (vanilla JS over the plugin REST API). */
( () => {
	'use strict';

	const config = window.academyManagerAdmin;
	const root = document.getElementById( 'am-admin' );
	if ( ! config || ! root ) {
		return;
	}
	const cache = {};

	// ---------- helpers ----------

	const esc = ( value ) => String( value ?? '' ).replace( /[&<>"']/g, ( c ) => ( { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[ c ] ) );
	const t = ( key, ...args ) => {
		let text = ( config.strings[ key ] ?? key ).replace( /%(\d)\$s/g, ( m, n ) => String( args[ n - 1 ] ?? '' ) );
		args.forEach( ( arg ) => {
			text = text.replace( /%s/, arg );
		} );
		return text;
	};
	const lang = () => config.locale.split( '_' ).slice( 0, 2 ).join( '-' );
	const pad = ( n ) => String( n ).padStart( 2, '0' );
	const parseDate = ( ymd ) => {
		const [ y, m, d ] = ymd.split( '-' ).map( Number );
		return new Date( y, m - 1, d );
	};
	const isoDate = ( d ) => `${ d.getFullYear() }-${ pad( d.getMonth() + 1 ) }-${ pad( d.getDate() ) }`;
	const addDays = ( ymd, n ) => {
		const d = parseDate( ymd );
		d.setDate( d.getDate() + n );
		return isoDate( d );
	};
	const addMonths = ( ym, n ) => {
		const d = new Date( +ym.slice( 0, 4 ), +ym.slice( 5, 7 ) - 1 + n, 1 );
		return `${ d.getFullYear() }-${ pad( d.getMonth() + 1 ) }`;
	};
	const capitalize = ( s ) => s.charAt( 0 ).toUpperCase() + s.slice( 1 );
	const fmt = ( ymd, options ) => new Intl.DateTimeFormat( lang(), options ).format( parseDate( ymd ) );
	const shortDate = ( ymd ) => fmt( ymd, { day: 'numeric', month: 'numeric' } );
	const dayDate = ( ymd ) => capitalize( fmt( ymd, { weekday: 'short' } ) ) + ' ' + shortDate( ymd );
	const fullDate = ( ymd ) => fmt( ymd, { day: 'numeric', month: 'numeric', year: 'numeric' } );
	const monthTitle = ( ym ) => capitalize( fmt( ym + '-01', { month: 'long', year: 'numeric' } ) );
	const weekdayName = ( n ) => capitalize( fmt( addDays( '2024-01-01', n - 1 ), { weekday: 'long' } ) );
	const money = ( minor, currency = config.currency ) => ( minor === null || minor === undefined ? '—' : new Intl.NumberFormat( lang(), { style: 'currency', currency, maximumFractionDigits: minor % 100 ? 2 : 0 } ).format( minor / 100 ) );
	const hm = ( time ) => String( time || '' ).slice( 0, 5 );
	const duration = ( m ) => ( m >= 60 ? Math.floor( m / 60 ) + ' h ' : '' ) + ( m % 60 ? ( m % 60 ) + ' min' : ( m ? '' : '0 min' ) );
	const fullName = ( p ) => ( p ? `${ p.first_name } ${ p.last_name }` : '' );
	const shortName = ( p ) => ( p ? `${ p.first_name } ${ String( p.last_name ).charAt( 0 ) }.` : '' );
	const badge = ( text, color = '' ) => `<span class="am-badge ${ color }">${ esc( text ) }</span>`;
	const toMinor = ( v ) => Math.round( parseFloat( String( v ).replace( ',', '.' ) ) * 100 );

	const notice = ( message, type = 'success' ) => {
		const el = document.createElement( 'div' );
		el.className = `am-toast ${ type }`;
		el.setAttribute( 'role', type === 'error' ? 'alert' : 'status' );
		el.textContent = message;
		document.body.appendChild( el );
		setTimeout( () => el.remove(), 4000 );
	};

	const api = async ( path, method = 'GET', body ) => {
		const headers = { Accept: 'application/json', 'X-WP-Nonce': config.nonce };
		if ( body !== undefined ) {
			headers[ 'Content-Type' ] = 'application/json';
		}
		const url = config.root + path.replace( '?', config.root.includes( '?' ) ? '&' : '?' );
		const response = await fetch( url, { method, headers, credentials: 'same-origin', body: body === undefined ? undefined : JSON.stringify( body ) } );
		const data = await response.json().catch( () => ( {} ) );
		if ( ! response.ok ) {
			throw new Error( data.message || t( 'error_generic' ) );
		}
		return data;
	};

	const run = async ( fn ) => {
		try {
			await fn();
		} catch ( error ) {
			notice( error.message || t( 'error_generic' ), 'error' );
		}
	};

	const load = async ( key, path ) => {
		if ( ! cache[ key ] ) {
			cache[ key ] = await api( path );
		}
		return cache[ key ];
	};
	const teachers = () => load( 'teachers', '/admin/teachers' );
	const students = () => load( 'students', '/admin/students' );
	const reasons = () => load( 'reasons', '/admin/cancellation-reasons' );
	const byId = ( list ) => Object.fromEntries( list.map( ( x ) => [ Number( x.id ), x ] ) );

	const options = ( list, selected, label = fullName, empty = '' ) =>
		( empty !== false ? `<option value="">${ esc( empty ) }</option>` : '' ) +
		list.map( ( x ) => `<option value="${ esc( x.id ) }"${ String( x.id ) === String( selected ) ? ' selected' : '' }>${ esc( label( x ) ) }</option>` ).join( '' );

	const formData = ( form ) => {
		const data = {};
		new FormData( form ).forEach( ( value, key ) => {
			data[ key ] = value;
		} );
		form.querySelectorAll( 'input[type=checkbox]' ).forEach( ( box ) => {
			data[ box.name ] = box.checked;
		} );
		return data;
	};

	const onSubmit = ( selector, handler ) => {
		root.querySelectorAll( selector ).forEach( ( form ) => form.addEventListener( 'submit', ( event ) => {
			event.preventDefault();
			const button = form.querySelector( '[type=submit]' );
			if ( button ) {
				button.disabled = true;
			}
			run( () => handler( formData( form ), form ) ).finally( () => {
				if ( button ) {
					button.disabled = false;
				}
			} );
		} ) );
	};
	const onClick = ( selector, handler ) => {
		root.querySelectorAll( selector ).forEach( ( el ) => el.addEventListener( 'click', ( event ) => {
			event.preventDefault();
			run( () => handler( el.dataset, el ) );
		} ) );
	};

	const page = ( title, subtitle, body ) => {
		root.innerHTML = `<div class="am-head"><div><h1>${ esc( title ) }</h1>${ subtitle ? `<p class="am-sub">${ esc( subtitle ) }</p>` : '' }</div></div>${ body }`;
	};
	const stat = ( value, label, color = '' ) => `<div class="am-card am-stat ${ color }"><div class="am-stat-value">${ esc( value ) }</div><div class="am-stat-label">${ esc( label ) }</div></div>`;
	const table = ( headers, rows, empty ) =>
		rows.length
			? `<div class="am-table-wrap"><table class="am-table"><thead><tr>${ headers.map( ( h ) => `<th>${ esc( h ) }</th>` ).join( '' ) }</tr></thead><tbody>${ rows.map( ( r ) => `<tr>${ r.map( ( c ) => `<td>${ c }</td>` ).join( '' ) }</tr>` ).join( '' ) }</tbody></table></div>`
			: `<p class="am-empty">${ esc( empty || t( 'nothing_here' ) ) }</p>`;
	const monthNav = ( ym ) => `<div class="am-nav"><button type="button" class="button" data-month="${ addMonths( ym, -1 ) }" aria-label="${ esc( t( 'previous_month' ) ) }">‹</button><strong>${ esc( monthTitle( ym ) ) }</strong><button type="button" class="button" data-month="${ addMonths( ym, 1 ) }" aria-label="${ esc( t( 'next_month' ) ) }">›</button></div>`;
	const loading = () => {
		root.innerHTML = `<p class="am-empty">${ esc( t( 'loading' ) ) }</p>`;
	};
	const lessonStatus = ( l ) => {
		const colors = { completed: 'green', not_attended: 'orange', cancelled: 'red', scheduled: '' };
		return badge( t( 'status_' + l.status ), colors[ l.status ] );
	};
	const download = ( file ) => {
		const bytes = Uint8Array.from( atob( file.body ), ( c ) => c.charCodeAt( 0 ) );
		const url = URL.createObjectURL( new Blob( [ bytes ], { type: file.mime } ) );
		const a = document.createElement( 'a' );
		a.href = url;
		a.download = file.filename;
		document.body.appendChild( a );
		a.click();
		a.remove();
		URL.revokeObjectURL( url );
	};
	const typeLabel = ( l ) => {
		if ( l.type === 'substitution' ) {
			return l.substitute_for ? t( 'substitute_for', l.substitute_for ) : t( 'type_substitution_line' );
		}
		return t( 'line_' + l.type );
	};
	const endTime = ( start, length ) => {
		const [ h, m ] = start.split( ':' ).map( Number );
		const total = h * 60 + m + Number( length );
		return `${ pad( Math.floor( total / 60 ) ) }:${ pad( total % 60 ) }`;
	};

	const state = {
		month: config.today.slice( 0, 7 ),
		week: 0,
		reportTeacher: null,
		auditPage: 1,
	};

	const screens = {};

	// ---------- Overview (Přehled) ----------

	screens.overview = async () => {
		loading();
		const [ o, notes ] = await Promise.all( [ api( '/admin/overview' ), api( '/admin/notifications' ) ] );
		const attention = [];
		if ( o.open_requests ) {
			attention.push( `<li>${ esc( t( 'open_requests_count', o.open_requests ) ) } <a href="${ esc( config.pages.requests ) }">${ esc( t( 'handle' ) ) }</a></li>` );
		}
		o.generation_issues.forEach( ( i ) => attention.push( `<li>${ esc( t( 'collision_on', dayDate( i.occurrence_date ) ) ) } <a href="${ esc( config.pages.schedule ) }">${ esc( t( 'resolve' ) ) }</a></li>` ) );
		if ( o.unrecorded ) {
			attention.push( `<li>${ esc( t( 'unrecorded_count', o.unrecorded ) ) }${ o.unrecorded_by.length ? ' · ' + esc( o.unrecorded_by.join( ', ' ) ) : '' }</li>` );
		}
		if ( o.low_prepaid.length ) {
			attention.push( `<li>${ esc( t( 'low_prepaid_list', o.low_prepaid.join( ', ' ) ) ) } <a href="${ esc( config.pages.students ) }">${ esc( t( 'open' ) ) }</a></li>` );
		}
		page(
			t( 'menu_overview' ),
			capitalize( fmt( o.date, { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' } ) ) + ' · ' + t( 'overview_sub' ),
			`<div class="am-stats">
				${ stat( o.lessons.length, t( 'today_lessons' ) ) }
				${ stat( o.open_requests, t( 'waiting_substitute' ), o.open_requests ? 'orange' : '' ) }
				${ stat( o.unrecorded, t( 'unrecorded_attendance' ), o.unrecorded ? 'orange' : '' ) }
				${ stat( o.generation_issues.length, t( 'schedule_collisions' ), o.generation_issues.length ? 'red' : '' ) }
				${ stat( `${ o.feeds_active } / ${ o.teachers_active }`, t( 'calendars_active' ) ) }
			</div>
			<div class="am-grid">
				<div class="am-card"><h2>${ esc( t( 'today_lessons' ) ) } · ${ esc( dayDate( o.date ) ) }</h2>
					${ table( [ t( 'time' ), t( 'teacher' ), t( 'student' ), t( 'status' ) ], o.lessons.map( ( l ) => [
						esc( l.start_time ),
						esc( l.teacher ),
						esc( l.student ) + ( l.is_trial ? ' ' + badge( t( 'trial' ), 'blue' ) : '' ) + ( l.is_makeup ? ' ' + badge( t( 'makeup' ), 'blue' ) : '' ),
						l.substitution && l.status === 'scheduled' ? badge( t( 'substitute_by', l.teacher ), 'blue' ) : lessonStatus( l ),
					] ), t( 'no_lessons_today' ) ) }
				</div>
				<div>
					<div class="am-card"><h2>${ esc( t( 'needs_attention' ) ) }</h2>${ attention.length ? `<ul class="am-list">${ attention.join( '' ) }</ul>` : `<p class="am-empty">${ esc( t( 'all_done' ) ) }</p>` }</div>
					<div class="am-card"><h2>${ esc( t( 'menu_payroll' ) ) } · ${ esc( monthTitle( o.payroll.month ) ) }</h2>
						<p>${ esc( o.payroll.status === 'locked' ? t( 'month_closed' ) : t( 'month_open_hint' ) ) }</p>
						<p><strong>${ esc( t( 'lessons_so_far', o.payroll.lessons ) ) }</strong> · ${ esc( money( o.payroll.amount_minor, o.payroll.currency ) ) }</p>
						<a class="button" href="${ esc( config.pages.payroll ) }">${ esc( t( 'open_payroll' ) ) }</a>
					</div>
					<div class="am-card"><h2>${ esc( t( 'notifications' ) ) }${ notes.unread ? ' ' + badge( notes.unread, 'blue' ) : '' }</h2>
						${ notes.items.length ? `<ul class="am-list">${ notes.items.slice( 0, 10 ).map( ( n ) => `<li class="${ n.read ? '' : 'am-unread' }"><strong>${ esc( n.title ) }</strong><br><span class="am-muted">${ [ n.student, n.date ? dayDate( n.date ) : '', n.time ].filter( Boolean ).map( esc ).join( ' · ' ) }</span>${ n.note ? `<br><span class="am-muted">${ esc( n.note ) }</span>` : '' }</li>` ).join( '' ) }</ul>` : `<p class="am-empty">${ esc( t( 'no_notifications' ) ) }</p>` }
						${ notes.unread ? `<button type="button" class="button" id="am-read">${ esc( t( 'mark_read' ) ) }</button>` : '' }
					</div>
				</div>
			</div>`
		);
		onClick( '#am-read', async () => {
			await api( '/admin/notifications/read', 'POST', {} );
			screens.overview();
		} );
	};

	// ---------- Schedule and lessons (Rozvrh a lekce) ----------

	screens.schedule = async () => {
		loading();
		const base = parseDate( config.today );
		const monday = addDays( config.today, -( ( base.getDay() + 6 ) % 7 ) + state.week * 7 );
		const sunday = addDays( monday, 6 );
		const [ ts, ss, lessons, rules, issues, rs ] = await Promise.all( [
			teachers(), students(), api( `/admin/lessons?from=${ monday }&to=${ sunday }` ), api( '/admin/schedules' ), api( '/admin/generation-issues' ), reasons(),
		] );
		const T = byId( ts );
		const S = byId( ss );
		const activeT = ts.filter( ( x ) => x.is_active );
		const activeS = ss.filter( ( x ) => Number( x.is_active ) );
		const days = [ ...Array( 7 ).keys() ].map( ( i ) => addDays( monday, i ) );
		const cell = ( l ) => {
			const sub = l.actual_teacher_id !== l.scheduled_teacher_id;
			const color = l.status === 'cancelled' ? 'red' : sub ? 'blue' : l.status === 'completed' ? 'green' : l.status === 'not_attended' ? 'orange' : '';
			return `<button type="button" class="am-lesson ${ color }" data-lesson="${ l.id }">
				<strong>${ esc( hm( l.start_time ) ) }–${ esc( hm( l.end_time ) ) }</strong>
				<span>${ esc( T[ l.actual_teacher_id ]?.first_name || '' ) }${ sub ? ' (' + esc( t( 'for_teacher', T[ l.scheduled_teacher_id ]?.first_name || '' ) ) + ')' : '' } · ${ esc( shortName( S[ l.student_id ] ) ) }</span>
				${ Number( l.is_trial ) ? `<em>${ esc( t( 'trial' ) ) }</em>` : '' }${ Number( l.is_makeup ) ? `<em>${ esc( t( 'makeup' ) ) }</em>` : '' }
			</button>`;
		};
		const range = new Intl.DateTimeFormat( lang(), { day: 'numeric', month: 'numeric' } ).formatRange( parseDate( monday ), parseDate( sunday ) );
		page(
			t( 'menu_schedule' ),
			t( 'schedule_sub' ),
			`<div class="am-nav"><button type="button" class="button" data-week="-1" aria-label="${ esc( t( 'previous_week' ) ) }">‹</button><strong>${ esc( t( 'week_of', range ) ) }</strong><button type="button" class="button" data-week="1" aria-label="${ esc( t( 'next_week' ) ) }">›</button>
				<span class="am-legend">${ badge( t( 'status_scheduled' ) ) }${ badge( t( 'status_completed' ), 'green' ) }${ badge( t( 'type_substitution_line' ), 'blue' ) }${ badge( t( 'status_not_attended' ), 'orange' ) }${ badge( t( 'status_cancelled' ), 'red' ) }</span></div>
			<div class="am-week">${ days.map( ( d ) => `<div class="am-day${ d === config.today ? ' am-today' : '' }"><h3>${ esc( dayDate( d ) ) }</h3>${ lessons.filter( ( l ) => l.lesson_date === d ).map( cell ).join( '' ) || '<p class="am-muted">—</p>' }</div>` ).join( '' ) }</div>
			<div id="am-lesson-panel"></div>
			${ issues.length ? `<div class="am-card am-alert"><h2>${ esc( t( 'schedule_collisions' ) ) }</h2><ul class="am-list">${ issues.map( ( i ) => `<li>${ esc( dayDate( i.occurrence_date ) ) } · ${ esc( t( 'collision_explain' ) ) }</li>` ).join( '' ) }</ul></div>` : '' }
			<div class="am-grid">
				<form class="am-card" id="am-rule"><h2>${ esc( t( 'new_rule' ) ) }</h2>
					<label>${ esc( t( 'teacher' ) ) }<select name="teacher_id" required>${ options( activeT, '' ) }</select></label>
					<label>${ esc( t( 'student' ) ) }<select name="student_id" required>${ options( activeS, '' ) }</select></label>
					<label>${ esc( t( 'weekday' ) ) }<select name="weekday">${ [ 1, 2, 3, 4, 5, 6, 7 ].map( ( n ) => `<option value="${ n }">${ esc( weekdayName( n ) ) }</option>` ).join( '' ) }</select></label>
					<div class="am-row"><label>${ esc( t( 'start' ) ) }<input type="time" name="start_time" required step="300"></label><label>${ esc( t( 'length' ) ) }<select name="length"><option>30</option><option selected>45</option><option>60</option></select></label></div>
					<div class="am-row"><label>${ esc( t( 'valid_from' ) ) }<input type="date" name="valid_from" required value="${ esc( config.today ) }"></label><label>${ esc( t( 'valid_to' ) ) }<input type="date" name="valid_to"></label></div>
					<p class="am-muted">${ esc( t( 'rule_hint' ) ) }</p>
					<button class="button button-primary" type="submit">${ esc( t( 'save' ) ) }</button>
				</form>
				<form class="am-card" id="am-one-off"><h2>${ esc( t( 'one_off_lesson' ) ) }</h2>
					<label>${ esc( t( 'teacher' ) ) }<select name="teacher_id" required>${ options( activeT, '' ) }</select></label>
					<label>${ esc( t( 'student' ) ) }<select name="student_id" required>${ options( activeS, '' ) }</select></label>
					<div class="am-row"><label>${ esc( t( 'date' ) ) }<input type="date" name="lesson_date" required></label><label>${ esc( t( 'start' ) ) }<input type="time" name="start_time" required step="300"></label><label>${ esc( t( 'length' ) ) }<select name="length"><option>30</option><option selected>45</option><option>60</option></select></label></div>
					<label class="am-check"><input type="checkbox" name="is_trial"> ${ esc( t( 'trial' ) ) }</label>
					<button class="button button-primary" type="submit">${ esc( t( 'save' ) ) }</button>
					<hr>
					<p class="am-muted">${ esc( t( 'generation_hint' ) ) }</p>
					<button class="button" type="button" id="am-generate">${ esc( t( 'run_generation' ) ) }</button>
				</form>
			</div>
			<div class="am-card"><h2>${ esc( t( 'rules' ) ) }</h2>
				${ table( [ t( 'teacher' ), t( 'student' ), t( 'weekday' ), t( 'time' ), t( 'valid_from' ), t( 'valid_to' ), '' ], rules.filter( ( r ) => Number( r.is_active ) && ( ! r.valid_to || r.valid_to >= config.today ) ).map( ( r ) => [
					esc( fullName( T[ r.teacher_id ] ) ),
					esc( fullName( S[ r.student_id ] ) ),
					esc( weekdayName( Number( r.weekday ) ) ),
					`${ esc( hm( r.start_time ) ) }–${ esc( hm( r.end_time ) ) }`,
					esc( fullDate( r.valid_from ) ),
					r.valid_to ? esc( fullDate( r.valid_to ) ) : '—',
					`<form class="am-inline am-end-rule" data-id="${ r.id }"><input type="date" name="valid_to" required aria-label="${ esc( t( 'valid_to' ) ) }"><button class="button" type="submit">${ esc( t( 'end_rule' ) ) }</button></form>`,
				] ), t( 'no_rules' ) ) }
			</div>`
		);
		onClick( '[data-week]', ( d ) => {
			state.week += Number( d.week );
			screens.schedule();
		} );
		onSubmit( '#am-rule', async ( data ) => {
			await api( '/admin/schedules', 'POST', { ...data, end_time: endTime( data.start_time, data.length ), valid_to: data.valid_to || null } );
			notice( t( 'saved' ) );
			screens.schedule();
		} );
		onSubmit( '#am-one-off', async ( data ) => {
			await api( '/admin/lessons', 'POST', { ...data, end_time: endTime( data.start_time, data.length ) } );
			notice( t( 'saved' ) );
			screens.schedule();
		} );
		onSubmit( '.am-end-rule', async ( data, form ) => {
			await api( `/admin/schedules/${ form.dataset.id }`, 'PATCH', { valid_to: data.valid_to } );
			notice( t( 'saved' ) );
			screens.schedule();
		} );
		onClick( '#am-generate', async () => {
			await api( '/admin/generation/run', 'POST', {} );
			notice( t( 'generation_done' ) );
			screens.schedule();
		} );
		onClick( '[data-lesson]', ( d ) => lessonPanel( lessons.find( ( l ) => String( l.id ) === d.lesson ), T, S, rs, activeT ) );
	};

	const lessonPanel = ( l, T, S, rs, activeT ) => {
		const panel = root.querySelector( '#am-lesson-panel' );
		const missed = l.status === 'not_attended' || l.status === 'cancelled';
		const reasonOptions = rs.filter( ( r ) => Number( r.is_active ) ).map( ( r ) => `<option value="${ esc( r.code ) }"${ String( r.id ) === String( l.cancellation_reason_id ) ? ' selected' : '' }>${ esc( r.label ) }</option>` ).join( '' );
		panel.innerHTML = `<div class="am-card am-panel">
			<button type="button" class="am-close" aria-label="${ esc( t( 'close' ) ) }">×</button>
			<h2>${ esc( fullName( S[ l.student_id ] ) ) } · ${ esc( dayDate( l.lesson_date ) ) } ${ esc( hm( l.start_time ) ) }–${ esc( hm( l.end_time ) ) }</h2>
			<p>${ lessonStatus( l ) } ${ esc( t( 'teacher' ) ) }: <strong>${ esc( fullName( T[ l.actual_teacher_id ] ) ) }</strong>${ l.actual_teacher_id !== l.scheduled_teacher_id ? ' · ' + esc( t( 'planned_teacher', fullName( T[ l.scheduled_teacher_id ] ) ) ) : '' } · ${ esc( t( 'payroll_status' ) ) }: ${ esc( t( 'payroll_' + l.payroll_status ) ) }</p>
			<div class="am-grid">
				${ l.status === 'scheduled' ? `<form class="am-sub-card" id="am-move"><h3>${ esc( t( 'move_lesson' ) ) }</h3>
					<div class="am-row"><label>${ esc( t( 'date' ) ) }<input type="date" name="lesson_date" value="${ esc( l.lesson_date ) }" required></label><label>${ esc( t( 'start' ) ) }<input type="time" name="start_time" value="${ esc( hm( l.start_time ) ) }" required></label><label>${ esc( t( 'end' ) ) }<input type="time" name="end_time" value="${ esc( hm( l.end_time ) ) }" required></label></div>
					<button class="button button-primary" type="submit">${ esc( t( 'save' ) ) }</button></form>` : '' }
				<form class="am-sub-card" id="am-status"><h3>${ esc( t( 'change_status' ) ) }</h3>
					<label>${ esc( t( 'status' ) ) }<select name="status">${ [ 'completed', 'not_attended', 'cancelled', 'scheduled' ].map( ( s ) => `<option value="${ s }"${ s === l.status ? ' selected' : '' }>${ esc( t( 'status_' + s ) ) }</option>` ).join( '' ) }</select></label>
					<label>${ esc( t( 'reason' ) ) }<select name="reason"><option value="">—</option>${ reasonOptions }</select></label>
					<label>${ esc( t( 'cancelled_by' ) ) }<select name="source">${ [ 'school', 'teacher', 'parent', 'child', 'other' ].map( ( s ) => `<option value="${ s }"${ s === l.cancellation_source ? ' selected' : '' }>${ esc( t( 'source_' + s ) ) }</option>` ).join( '' ) }</select></label>
					<button class="button button-primary" type="submit">${ esc( t( 'save' ) ) }</button></form>
				${ missed ? `<form class="am-sub-card" id="am-makeup"><h3>${ esc( t( 'create_makeup' ) ) }</h3>
					<label>${ esc( t( 'teacher' ) ) }<select name="teacher_id">${ options( activeT, l.actual_teacher_id, fullName, false ) }</select></label>
					<div class="am-row"><label>${ esc( t( 'date' ) ) }<input type="date" name="lesson_date" required></label><label>${ esc( t( 'start' ) ) }<input type="time" name="start_time" value="${ esc( hm( l.start_time ) ) }" required></label><label>${ esc( t( 'end' ) ) }<input type="time" name="end_time" value="${ esc( hm( l.end_time ) ) }" required></label></div>
					<button class="button button-primary" type="submit">${ esc( t( 'save' ) ) }</button></form>` : '' }
				${ missed && l.payroll_status === 'pending' ? `<div class="am-sub-card"><h3>${ esc( t( 'decide_absence' ) ) }</h3><p class="am-muted">${ esc( t( 'decide_hint' ) ) }</p>
					<button class="button" data-decide="non_payable">${ esc( t( 'decide_makeup' ) ) }</button> <button class="button" data-decide="payable">${ esc( t( 'decide_pay' ) ) }</button></div>` : '' }
			</div></div>`;
		panel.scrollIntoView( { behavior: 'smooth', block: 'nearest' } );
		onClick( '.am-close', () => {
			panel.innerHTML = '';
		} );
		onSubmit( '#am-move', async ( data ) => {
			await api( `/admin/lessons/${ l.id }`, 'PATCH', data );
			notice( t( 'saved' ) );
			screens.schedule();
		} );
		onSubmit( '#am-status', async ( data ) => {
			const body = { status: data.status };
			if ( data.status === 'not_attended' || data.status === 'cancelled' ) {
				body.reason = data.reason;
			}
			if ( data.status === 'cancelled' ) {
				body.source = data.source;
			}
			await api( `/admin/lessons/${ l.id }`, 'PATCH', body );
			notice( t( 'saved' ) );
			screens.schedule();
		} );
		onSubmit( '#am-makeup', async ( data ) => {
			await api( `/admin/lessons/${ l.id }/makeup`, 'POST', data );
			notice( t( 'saved' ) );
			screens.schedule();
		} );
		onClick( '[data-decide]', async ( d ) => {
			await api( `/admin/lessons/${ l.id }/payroll`, 'POST', { payroll_status: d.decide } );
			notice( t( 'saved' ) );
			screens.schedule();
		} );
	};

	// ---------- Requests (Zástupy a žádosti) ----------

	screens.requests = async () => {
		loading();
		const [ list, ts ] = await Promise.all( [ api( '/admin/requests' ), teachers() ] );
		const open = list.filter( ( r ) => r.status === 'requested' );
		const done = list.filter( ( r ) => r.status !== 'requested' ).slice( 0, 50 );
		const statusColor = { approved: 'green', rejected: 'red', cancelled: '' };
		const lessonLine = ( r ) => ( r.lesson_date ? `${ dayDate( r.lesson_date ) }, ${ hm( r.start_time ) }–${ hm( r.end_time ) }` : '' );
		const studentLine = ( r ) => ( r.student_first_name ? `${ r.student_first_name } ${ String( r.student_last_name || '' ).charAt( 0 ) }.` : '' );
		page(
			t( 'menu_requests' ),
			t( 'waiting_count', open.length ),
			`${ open.map( ( r ) => `<div class="am-card am-request">
				<div class="am-request-head"><h2>${ esc( t( 'cannot_teach_title', r.teacher_first_name || '' ) ) }</h2>${ badge( t( 'waiting' ), 'orange' ) }</div>
				<p><strong>${ esc( t( 'type_' + r.type ) ) }</strong> · ${ esc( [ studentLine( r ), lessonLine( r ) ].filter( Boolean ).join( ' · ' ) ) }</p>
				${ r.message ? `<p>${ esc( t( 'message_label' ) ) }: ${ esc( r.message ) }</p>` : '' }
				${ r.type === 'substitution' ? `<p>${ esc( t( 'proposed_substitute' ) ) }: <strong>${ esc( r.proposed_first_name ? r.proposed_first_name + ' ' + ( r.proposed_last_name || '' ) : t( 'no_proposal' ) ) }</strong></p>` : '' }
				<form class="am-inline am-approve" data-id="${ r.id }">
					${ r.type === 'substitution' ? `<label>${ esc( t( 'substitute' ) ) }<select name="teacher_id" required>${ options( ts.filter( ( x ) => x.is_active && Number( x.id ) !== Number( r.teacher_id ) ), r.proposed_teacher_id || '' ) }</select></label>` : '' }
					<label>${ esc( t( 'note_for_teacher' ) ) }<input type="text" name="note" maxlength="500"></label>
					<button class="button button-primary" type="submit">${ esc( r.type === 'substitution' ? t( 'approve_substitute' ) : t( 'approve' ) ) }</button>
					<button class="button" type="button" data-reject="${ r.id }">${ esc( t( 'reject' ) ) }</button>
				</form>
			</div>` ).join( '' ) || `<div class="am-card"><p class="am-empty">${ esc( t( 'no_open_requests' ) ) }</p></div>` }
			<div class="am-card am-help"><h2>${ esc( t( 'how_substitution_works' ) ) }</h2><ol><li>${ esc( t( 'sub_step1' ) ) }</li><li>${ esc( t( 'sub_step2' ) ) }</li><li>${ esc( t( 'sub_step3' ) ) }</li><li>${ esc( t( 'sub_step4' ) ) }</li></ol><p class="am-muted">${ esc( t( 'sub_history' ) ) }</p></div>
			<div class="am-card"><h2>${ esc( t( 'history' ) ) }</h2>${ table( [ t( 'teacher' ), t( 'type' ), t( 'lesson' ), t( 'status' ), t( 'substitute' ), t( 'note' ) ], done.map( ( r ) => [
				esc( r.teacher_first_name ),
				esc( t( 'type_' + r.type ) ),
				esc( [ studentLine( r ), lessonLine( r ) ].filter( Boolean ).join( ' · ' ) ),
				badge( t( 'request_' + r.status ), statusColor[ r.status ] ),
				esc( r.assigned_first_name || '' ),
				esc( r.resolution_note || '' ),
			] ) ) }</div>`
		);
		onSubmit( '.am-approve', async ( data, form ) => {
			const body = { note: data.note };
			if ( data.teacher_id ) {
				body.teacher_id = Number( data.teacher_id );
			}
			await api( `/admin/requests/${ form.dataset.id }/approve`, 'POST', body );
			notice( t( 'saved' ) );
			screens.requests();
		} );
		onClick( '[data-reject]', async ( d, el ) => {
			const note = el.closest( 'form' ).querySelector( '[name=note]' ).value;
			await api( `/admin/requests/${ d.reject }/reject`, 'POST', { note } );
			notice( t( 'saved' ) );
			screens.requests();
		} );
	};

	// ---------- Payroll (Výplaty) ----------

	screens.payroll = async () => {
		loading();
		const [ s, rs ] = await Promise.all( [ api( `/admin/payroll/${ state.month }` ), reasons() ] );
		const reasonLabel = ( code ) => rs.find( ( r ) => r.code === code )?.label || code || '';
		const locked = s.status === 'locked';
		const problems = s.problems;
		const blocked = problems.unrecorded.length + problems.undecided.length + problems.missing_rate.length;
		const c = ( tr, k ) => tr.counts[ k ];
		const kinds = [ 'taught', 'substitution', 'makeup', 'trial', 'paid_cancelled' ];
		page(
			t( 'menu_payroll' ),
			t( 'payroll_sub' ),
			`${ monthNav( state.month ) }
			<div class="am-stats">
				${ stat( s.lessons, t( 'lessons_to_pay' ) ) }
				${ stat( money( s.amount_minor, s.currency ), t( 'total_to_pay' ) ) }
				${ stat( locked ? t( 'month_locked' ) : t( 'month_open' ), t( 'month_state' ), locked ? 'green' : '' ) }
			</div>
			<div class="am-card">${ table( [ t( 'teacher' ), t( 'line_taught' ), t( 'type_substitution_line' ), t( 'line_makeup' ), t( 'line_trial' ), t( 'line_paid_cancelled' ), t( 'lessons_total' ), t( 'amount' ) ],
				s.teachers.map( ( tr ) => [ `<a href="#" data-report="${ tr.teacher_id }">${ esc( tr.first_name + ' ' + tr.last_name ) }</a>`, ...kinds.map( ( k ) => c( tr, k ) ), `<strong>${ tr.lessons }</strong>`, `<strong>${ esc( money( tr.amount_minor, s.currency ) ) }</strong>` ] )
					.concat( s.teachers.length ? [ [ `<strong>${ esc( t( 'total' ) ) }</strong>`, ...kinds.map( ( k ) => s.teachers.reduce( ( a, tr ) => a + c( tr, k ), 0 ) ), `<strong>${ s.lessons }</strong>`, `<strong>${ esc( money( s.amount_minor, s.currency ) ) }</strong>` ] ] : [] ),
				t( 'no_payroll_lessons' ) ) }</div>
			<div class="am-card"><h2>${ esc( t( 'paid_cancelled_why' ) ) }</h2>${ table( [ t( 'teacher' ), t( 'student' ), t( 'date' ), t( 'reason' ) ], s.paid_cancelled.map( ( l ) => {
				const tr = s.teachers.find( ( x ) => x.teacher_id === l.teacher_id );
				return [ esc( tr ? tr.first_name : '' ), esc( shortName( l.student ) ), esc( shortDate( l.date ) ), esc( reasonLabel( l.reason ) ) ];
			} ), t( 'none' ) ) }</div>
			${ ! locked && blocked ? `<div class="am-card am-alert"><h2>${ esc( t( 'before_closing' ) ) }</h2><ul class="am-list">
				${ problems.unrecorded.length ? `<li>${ esc( t( 'problem_unrecorded', problems.unrecorded.length ) ) } <a href="${ esc( config.pages.schedule ) }">${ esc( t( 'open' ) ) }</a></li>` : '' }
				${ problems.undecided.length ? `<li>${ esc( t( 'problem_undecided', problems.undecided.length ) ) }<br>${ problems.undecided.map( ( id ) => `<span class="am-decide">#${ id } <button class="button button-small" data-decide="non_payable" data-id="${ id }">${ esc( t( 'decide_makeup' ) ) }</button> <button class="button button-small" data-decide="payable" data-id="${ id }">${ esc( t( 'decide_pay' ) ) }</button></span>` ).join( '' ) }</li>` : '' }
				${ problems.missing_rate.length ? `<li>${ esc( t( 'problem_missing_rate', problems.missing_rate.length ) ) } <a href="${ esc( config.pages.rates ) }">${ esc( t( 'menu_rates' ) ) }</a></li>` : '' }
			</ul></div>` : '' }
			<div class="am-card am-help"><p><strong>${ esc( t( 'payroll_steps_title' ) ) }</strong> ${ esc( t( 'payroll_steps' ) ) }</p>
				${ locked ? `<button class="button" id="am-unlock">${ esc( t( 'unlock_month' ) ) }</button>` : `<button class="button button-primary" id="am-close"${ blocked ? ' disabled' : '' }>${ esc( t( 'close_month' ) ) }</button>` }
				<button class="button" data-export="xlsx"${ locked ? '' : ' disabled' }>${ esc( t( 'export_excel' ) ) }</button>
				<button class="button" data-export="csv"${ locked ? '' : ' disabled' }>${ esc( t( 'export_csv' ) ) }</button>
			</div>`
		);
		onClick( '[data-month]', ( d ) => {
			state.month = d.month;
			screens.payroll();
		} );
		onClick( '[data-report]', ( d ) => {
			window.location.href = config.pages.reports + '&teacher=' + d.report + '&month=' + state.month;
		} );
		onClick( '[data-decide]', async ( d ) => {
			await api( `/admin/lessons/${ d.id }/payroll`, 'POST', { payroll_status: d.decide } );
			screens.payroll();
		} );
		onClick( '#am-close', async () => {
			if ( window.confirm( t( 'close_confirm' ) ) ) {
				await api( `/admin/payroll/${ state.month }/close`, 'POST', {} );
				notice( t( 'month_closed' ) );
				screens.payroll();
			}
		} );
		onClick( '#am-unlock', async () => {
			if ( window.confirm( t( 'unlock_confirm' ) ) ) {
				await api( `/admin/payroll/${ state.month }/unlock`, 'POST', {} );
				screens.payroll();
			}
		} );
		onClick( '[data-export]', async ( d ) => download( await api( `/admin/payroll/${ state.month }/export?format=${ d.export }` ) ) );
	};

	// ---------- Teacher reports (Výkazy učitelů) ----------

	screens.reports = async () => {
		loading();
		const ts = ( await teachers() ).filter( ( x ) => x.is_active );
		const params = new URLSearchParams( window.location.search );
		if ( ! state.reportTeacher && /^\d{4}-\d{2}$/.test( params.get( 'month' ) || '' ) ) {
			state.month = params.get( 'month' );
		}
		state.reportTeacher = state.reportTeacher || Number( params.get( 'teacher' ) ) || ( ts[ 0 ] && Number( ts[ 0 ].id ) );
		if ( ! state.reportTeacher ) {
			page( t( 'menu_reports' ), '', `<p class="am-empty">${ esc( t( 'no_teachers' ) ) }</p>` );
			return;
		}
		const r = await api( `/admin/payroll/${ state.month }/teachers/${ state.reportTeacher }` );
		const lines = r.lines.filter( ( l ) => l.decided );
		const total = lines.reduce( ( a, l ) => a + ( l.amount_minor || 0 ), 0 );
		const mins = lines.reduce( ( a, l ) => a + l.minutes, 0 );
		const byLength = [ 30, 45, 60 ].map( ( m ) => `${ m } min × ${ lines.filter( ( l ) => l.minutes === m ).length }` ).join( ' · ' );
		const rate = r.rate;
		const current = ts.find( ( x ) => Number( x.id ) === state.reportTeacher );
		page(
			t( 'menu_reports' ),
			t( 'reports_sub' ),
			`${ monthNav( state.month ) }
			<div class="am-tabs am-noprint">${ ts.map( ( x ) => `<button type="button" class="button${ Number( x.id ) === state.reportTeacher ? ' button-primary' : '' }" data-teacher="${ x.id }">${ esc( x.first_name ) }</button>` ).join( '' ) }</div>
			<h2 class="am-print-only">${ esc( fullName( current ) ) } · ${ esc( monthTitle( state.month ) ) }</h2>
			<div class="am-stats">
				${ stat( lines.length, t( 'lessons_in_month' ) ) }
				${ stat( duration( mins ), t( 'taught_time' ) ) }
				${ stat( lines.filter( ( l ) => l.type === 'trial' ).length, t( 'of_which_trial' ) ) }
				${ stat( money( total, r.currency ), t( 'total_month' ) ) }
			</div>
			<div class="am-card">${ table( [ t( 'date' ), t( 'day' ), t( 'student' ), t( 'type' ), t( 'length' ), t( 'amount' ) ], lines.map( ( l ) => [
				esc( shortDate( l.date ) ), esc( capitalize( fmt( l.date, { weekday: 'short' } ) ) ), esc( shortName( l.student ) ), esc( typeLabel( l ) ), `${ l.minutes } min`, esc( money( l.amount_minor, r.currency ) ),
			] ).concat( lines.length ? [ [ `<strong>${ esc( t( 'total' ) ) }</strong>`, '', '', esc( t( 'lessons_n', lines.length ) ), esc( duration( mins ) ), `<strong>${ esc( money( total, r.currency ) ) }</strong>` ] ] : [] ), t( 'no_payroll_lessons' ) ) }
				${ rate ? `<p class="am-muted"><strong>${ esc( t( 'rates_of', current?.first_name || '' ) ) }</strong> 30 min ${ esc( money( rate.price_30_minor, rate.currency ) ) } · 45 min ${ esc( money( rate.price_45_minor, rate.currency ) ) } · 60 min ${ esc( money( rate.price_60_minor, rate.currency ) ) } · ${ esc( t( 'trial' ) ) } ${ esc( money( rate.price_trial_minor, rate.currency ) ) } <a class="am-noprint" href="${ esc( config.pages.rates ) }">${ esc( t( 'edit_rates' ) ) }</a></p>` : `<p class="am-muted">${ esc( t( 'no_rate' ) ) } <a href="${ esc( config.pages.rates ) }">${ esc( t( 'edit_rates' ) ) }</a></p>` }
				<p class="am-muted"><strong>${ esc( t( 'by_length' ) ) }</strong> ${ esc( byLength ) }. ${ esc( t( 'by_length_hint' ) ) }</p>
			</div>
			<div class="am-noprint"><button class="button" id="am-print">${ esc( t( 'print' ) ) }</button> <button class="button" data-export="xlsx">${ esc( t( 'export_excel' ) ) }</button></div>`
		);
		onClick( '[data-month]', ( d ) => {
			state.month = d.month;
			screens.reports();
		} );
		onClick( '[data-teacher]', ( d ) => {
			state.reportTeacher = Number( d.teacher );
			screens.reports();
		} );
		onClick( '#am-print', () => window.print() );
		onClick( '[data-export]', async () => download( await api( `/admin/payroll/${ state.month }/export?format=xlsx&teacher_id=${ state.reportTeacher }` ) ) );
	};

	// ---------- Rates (Sazby učitelů) ----------

	screens.rates = async () => {
		loading();
		const rows = ( await api( '/admin/rates' ) ).filter( ( r ) => r.teacher.is_active );
		const major = ( v ) => ( v === undefined || v === null ? '' : ( Number( v ) / 100 ).toString() );
		const input = ( name, value, label ) => `<label class="am-money"><input type="number" name="${ name }" min="0" step="0.05" value="${ esc( major( value ) ) }" required aria-label="${ esc( label ) }"><span>${ esc( config.currency ) }</span></label>`;
		page(
			t( 'menu_rates' ),
			t( 'rates_sub' ),
			`<div class="am-card">${ table( [ t( 'teacher' ), t( 'lesson_30' ), t( 'lesson_45' ), t( 'lesson_60' ), t( 'trial' ), t( 'valid_from' ), '' ], rows.map( ( r ) => [
				`<strong>${ esc( fullName( r.teacher ) ) }</strong>${ r.rate ? `<br><span class="am-muted">${ esc( t( 'current_from', fullDate( r.rate.valid_from ) ) ) }</span>` : `<br>${ badge( t( 'no_rate' ), 'orange' ) }` }`,
				input( 'price_30', r.rate?.price_30_minor, t( 'lesson_30' ) ),
				input( 'price_45', r.rate?.price_45_minor, t( 'lesson_45' ) ),
				input( 'price_60', r.rate?.price_60_minor, t( 'lesson_60' ) ),
				input( 'price_trial', r.rate?.price_trial_minor, t( 'trial' ) ),
				`<input type="date" name="valid_from" required value="${ esc( config.today ) }" aria-label="${ esc( t( 'valid_from' ) ) }">`,
				`<button class="button button-primary" type="button" data-save="${ r.teacher.id }">${ esc( t( 'save' ) ) }</button>`,
			] ), t( 'no_teachers' ) ) }</div>
			<div class="am-card am-help"><h2>${ esc( t( 'how_rates_apply' ) ) }</h2><p>${ esc( t( 'rates_apply_text' ) ) }</p><h2>${ esc( t( 'rate_change' ) ) }</h2><p>${ esc( t( 'rate_change_text' ) ) }</p></div>`
		);
		onClick( '[data-save]', async ( d, el ) => {
			const row = el.closest( 'tr' );
			const v = ( n ) => row.querySelector( `[name=${ n }]` ).value;
			await api( `/admin/teachers/${ d.save }/rates`, 'POST', {
				price_30_minor: toMinor( v( 'price_30' ) ),
				price_45_minor: toMinor( v( 'price_45' ) ),
				price_60_minor: toMinor( v( 'price_60' ) ),
				price_trial_minor: toMinor( v( 'price_trial' ) ),
				valid_from: v( 'valid_from' ),
			} );
			notice( t( 'saved' ) );
			screens.rates();
		} );
	};

	// ---------- Students and packages (Žáci a balíčky) ----------

	screens.students = async () => {
		loading();
		delete cache.students;
		const [ list, all, ts, assignments, semesters ] = await Promise.all( [ api( '/admin/students/status' ), students(), teachers(), api( '/admin/assignments' ), api( '/admin/semesters' ) ] );
		const T = byId( ts );
		const teacherOf = ( id ) => assignments.filter( ( a ) => Number( a.student_id ) === Number( id ) && ( ! a.valid_to || a.valid_to >= config.today ) ).map( ( a ) => T[ a.teacher_id ]?.first_name ).filter( Boolean ).join( ', ' );
		const exhausted = list.filter( ( s ) => s.status.makeups && s.status.makeups.exhausted ).length;
		const low = list.filter( ( s ) => s.status.prepaid && s.status.prepaid.low );
		const inactive = all.filter( ( s ) => ! Number( s.is_active ) );
		page(
			t( 'menu_students' ),
			t( 'students_sub' ),
			`<div class="am-stats">${ stat( list.length, t( 'active_students' ) ) }${ stat( exhausted, t( 'makeups_exhausted_count' ), exhausted ? 'orange' : '' ) }${ stat( low.length, t( 'prepaid_running_out' ), low.length ? 'orange' : '' ) }</div>
			<div class="am-card">${ table( [ t( 'student' ), t( 'mode' ), t( 'teacher' ), t( 'makeups_semester' ), t( 'prepaid_lessons' ), '' ], list.map( ( s ) => {
				const m = s.status.makeups;
				const p = s.status.prepaid;
				return [
					`<strong>${ esc( fullName( s ) ) }</strong>`,
					esc( t( 'mode_' + s.mode ) ),
					esc( teacherOf( s.id ) ),
					m ? badge( t( m.exhausted ? 'makeups_exhausted' : 'makeups_used', m.used, m.total ), m.exhausted ? 'red' : '' ) : esc( t( 'by_agreement' ) ),
					p ? `${ esc( t( 'prepaid_left', p.remaining, p.total ) ) }${ p.low ? ' ' + badge( t( 'prepaid_low' ), 'orange' ) : '' }` : '—',
					`<button class="button" data-student="${ s.id }">${ esc( t( 'edit' ) ) }</button>`,
				];
			} ), t( 'no_students' ) ) }</div>
			<div id="am-student-panel"></div>
			<form class="am-card" id="am-new-student"><h2>${ esc( t( 'new_student' ) ) }</h2>
				<div class="am-row"><label>${ esc( t( 'first_name' ) ) }<input name="first_name" required maxlength="100"></label><label>${ esc( t( 'last_name' ) ) }<input name="last_name" required maxlength="100"></label>
				<label>${ esc( t( 'mode' ) ) }<select name="mode"><option value="school_studio">${ esc( t( 'mode_school_studio' ) ) }</option><option value="home">${ esc( t( 'mode_home' ) ) }</option></select></label></div>
				<button class="button button-primary" type="submit">${ esc( t( 'save' ) ) }</button>
			</form>
			${ inactive.length ? `<div class="am-card"><h2>${ esc( t( 'inactive_students' ) ) }</h2>${ inactive.map( ( s ) => `<span class="am-chip">${ esc( fullName( s ) ) } <button class="button-link" data-activate="${ s.id }">${ esc( t( 'activate' ) ) }</button></span>` ).join( ' ' ) }</div>` : '' }`
		);
		onSubmit( '#am-new-student', async ( data ) => {
			await api( '/admin/students', 'POST', data );
			notice( t( 'saved' ) );
			screens.students();
		} );
		onClick( '[data-activate]', async ( d ) => {
			await api( `/admin/students/${ d.activate }`, 'PATCH', { is_active: true } );
			screens.students();
		} );
		onClick( '[data-student]', async ( d ) => {
			const s = all.find( ( x ) => String( x.id ) === d.student );
			const packages = await api( `/admin/students/${ s.id }/packages` );
			const own = assignments.filter( ( a ) => Number( a.student_id ) === Number( s.id ) );
			const panel = root.querySelector( '#am-student-panel' );
			panel.innerHTML = `<div class="am-card am-panel"><button type="button" class="am-close" aria-label="${ esc( t( 'close' ) ) }">×</button><h2>${ esc( fullName( s ) ) }</h2>
				<div class="am-grid">
					<form class="am-sub-card" id="am-edit-student"><h3>${ esc( t( 'student' ) ) }</h3>
						<label>${ esc( t( 'mode' ) ) }<select name="mode"><option value="school_studio"${ s.mode === 'school_studio' ? ' selected' : '' }>${ esc( t( 'mode_school_studio' ) ) }</option><option value="home"${ s.mode === 'home' ? ' selected' : '' }>${ esc( t( 'mode_home' ) ) }</option></select></label>
						<label class="am-check"><input type="checkbox" name="is_active"${ Number( s.is_active ) ? ' checked' : '' }> ${ esc( t( 'active' ) ) }</label>
						<button class="button button-primary" type="submit">${ esc( t( 'save' ) ) }</button></form>
					<form class="am-sub-card" id="am-package"><h3>${ esc( t( 'new_package' ) ) }</h3>
						<label>${ esc( t( 'semester' ) ) }<select name="semester_id"><option value="">${ esc( t( 'package_by_count' ) ) }</option>${ semesters.map( ( x ) => `<option value="${ x.id }">${ esc( x.name + ' (' + x.school_year + ')' ) }</option>` ).join( '' ) }</select></label>
						<div class="am-row"><label>${ esc( t( 'lessons_total' ) ) }<input type="number" name="lessons_total" min="1" max="500" required></label><label>${ esc( t( 'valid_from' ) ) }<input type="date" name="date_from" value="${ esc( config.today ) }"></label></div>
						<p class="am-muted">${ esc( t( 'package_hint' ) ) }</p>
						<button class="button button-primary" type="submit">${ esc( t( 'save' ) ) }</button></form>
					<form class="am-sub-card" id="am-assign"><h3>${ esc( t( 'assign_teacher' ) ) }</h3>
						${ own.map( ( a ) => `<p>${ esc( fullName( T[ a.teacher_id ] ) ) } · ${ esc( fullDate( a.valid_from ) ) } – ${ a.valid_to ? esc( fullDate( a.valid_to ) ) : '…' }${ ! a.valid_to ? ` <button class="button-link" data-unassign="${ a.id }">${ esc( t( 'end_today' ) ) }</button>` : '' }</p>` ).join( '' ) }
						<label>${ esc( t( 'teacher' ) ) }<select name="teacher_id" required>${ options( ts.filter( ( x ) => x.is_active ), '' ) }</select></label>
						<label>${ esc( t( 'valid_from' ) ) }<input type="date" name="valid_from" value="${ esc( config.today ) }" required></label>
						<button class="button button-primary" type="submit">${ esc( t( 'save' ) ) }</button></form>
				</div>
				<h3>${ esc( t( 'packages' ) ) }</h3>${ table( [ t( 'valid_from' ), t( 'valid_to' ), t( 'lessons_total' ), t( 'semester' ) ], packages.map( ( p ) => [ esc( fullDate( p.date_from ) ), p.date_to ? esc( fullDate( p.date_to ) ) : '—', esc( p.lessons_total ), esc( semesters.find( ( x ) => String( x.id ) === String( p.semester_id ) )?.name || '' ) ] ), t( 'none' ) ) }
			</div>`;
			panel.scrollIntoView( { behavior: 'smooth' } );
			onClick( '.am-close', () => {
				panel.innerHTML = '';
			} );
			onSubmit( '#am-edit-student', async ( data ) => {
				await api( `/admin/students/${ s.id }`, 'PATCH', data );
				notice( t( 'saved' ) );
				screens.students();
			} );
			onSubmit( '#am-package', async ( data ) => {
				const body = { lessons_total: Number( data.lessons_total ) };
				if ( data.semester_id ) {
					body.semester_id = Number( data.semester_id );
				} else {
					body.date_from = data.date_from;
				}
				await api( `/admin/students/${ s.id }/packages`, 'POST', body );
				notice( t( 'saved' ) );
				screens.students();
			} );
			onSubmit( '#am-assign', async ( data ) => {
				await api( '/admin/assignments', 'POST', { ...data, student_id: s.id } );
				notice( t( 'saved' ) );
				screens.students();
			} );
			onClick( '[data-unassign]', async ( x ) => {
				await api( `/admin/assignments/${ x.unassign }`, 'PATCH', { valid_to: config.today } );
				screens.students();
			} );
		} );
	};

	// ---------- Makeup rules (Pravidla náhrad) ----------

	screens.rules = async () => {
		loading();
		delete cache.reasons;
		const [ rs, semesters ] = await Promise.all( [ reasons(), api( '/admin/semesters' ) ] );
		const current = semesters.find( ( s ) => s.date_from <= config.today && s.date_to >= config.today );
		page(
			t( 'menu_rules' ),
			t( 'rules_sub' ),
			`<div class="am-grid">
				<div class="am-card"><h2>${ esc( t( 'mode_school_studio' ) ) } ${ badge( t( 'fixed_rule' ), 'blue' ) }</h2><ul class="am-list"><li>${ esc( t( 'rule_school_1' ) ) }</li><li>${ esc( t( 'rule_school_2' ) ) }</li><li>${ esc( t( 'rule_school_3' ) ) }</li></ul>
					<p>${ current ? esc( t( 'current_semester', current.name, fullDate( current.date_from ), fullDate( current.date_to ) ) ) : badge( t( 'no_semester' ), 'orange' ) } <a href="${ esc( config.pages.settings ) }">${ esc( t( 'set_semesters' ) ) }</a></p></div>
				<div class="am-card"><h2>${ esc( t( 'mode_home' ) ) } ${ badge( t( 'by_agreement' ) ) }</h2><ul class="am-list"><li>${ esc( t( 'rule_home_1' ) ) }</li><li>${ esc( t( 'rule_home_2' ) ) }</li><li>${ esc( t( 'rule_home_3' ) ) }</li></ul></div>
				<div class="am-card"><h2>${ esc( t( 'prepaid_lessons' ) ) }</h2><ul class="am-list"><li>${ esc( t( 'rule_prepaid_1' ) ) }</li><li>${ esc( t( 'rule_prepaid_2' ) ) }</li><li>${ esc( t( 'rule_prepaid_3' ) ) }</li></ul></div>
				<div class="am-card"><h2>${ esc( t( 'teacher_cancels' ) ) }</h2><ul class="am-list"><li>${ esc( t( 'rule_teacher_1' ) ) }</li><li>${ esc( t( 'rule_teacher_2' ) ) }</li></ul></div>
			</div>
			<div class="am-card"><h2>${ esc( t( 'cancellation_reasons' ) ) }</h2><p class="am-muted">${ esc( t( 'reasons_hint' ) ) }</p>
				${ table( [ t( 'reason' ), t( 'payroll_rule' ), t( 'active' ), '' ], rs.map( ( r ) => [
					esc( r.label ),
					`<select name="payroll_rule" aria-label="${ esc( t( 'payroll_rule' ) ) }">${ [ 'threshold', 'payable', 'non_payable' ].map( ( x ) => `<option value="${ x }"${ x === r.payroll_rule ? ' selected' : '' }>${ esc( t( 'rule_' + x ) ) }</option>` ).join( '' ) }</select>`,
					`<input type="checkbox" name="is_active"${ Number( r.is_active ) ? ' checked' : '' } aria-label="${ esc( t( 'active' ) ) }">`,
					`<button class="button" data-reason="${ r.id }">${ esc( t( 'save' ) ) }</button>`,
				] ) ) }</div>`
		);
		onClick( '[data-reason]', async ( d, el ) => {
			const row = el.closest( 'tr' );
			await api( `/admin/cancellation-reasons/${ d.reason }`, 'PATCH', { payroll_rule: row.querySelector( '[name=payroll_rule]' ).value, is_active: row.querySelector( '[name=is_active]' ).checked } );
			delete cache.reasons;
			notice( t( 'saved' ) );
		} );
	};

	// ---------- Teachers (Učitelé) ----------

	screens.teachers = async () => {
		loading();
		delete cache.teachers;
		const ts = await teachers();
		const langOptions = ( selected ) => Object.entries( config.locales ).map( ( [ code, name ] ) => `<option value="${ esc( code ) }"${ code === selected ? ' selected' : '' }>${ esc( name ) }</option>` ).join( '' );
		page(
			t( 'menu_teachers' ),
			t( 'teachers_sub', config.app_url ),
			`<div class="am-card">${ table( [ t( 'teacher' ), t( 'username' ), t( 'language' ), t( 'status' ), '' ], ts.map( ( x ) => [
				`<strong>${ esc( fullName( x ) ) }</strong>`,
				esc( x.username ),
				`<select name="locale" data-locale="${ x.id }" aria-label="${ esc( t( 'language' ) ) }">${ langOptions( x.locale ) }</select>`,
				x.is_active ? badge( t( 'active' ), 'green' ) : badge( t( 'inactive' ) ),
				`<details class="am-actions"><summary class="button">${ esc( t( 'actions' ) ) }</summary><div>
					<form class="am-inline am-password" data-id="${ x.id }"><input type="password" name="password" minlength="10" autocomplete="new-password" required placeholder="${ esc( t( 'new_password' ) ) }" aria-label="${ esc( t( 'new_password' ) ) }"><button class="button" type="submit">${ esc( t( 'set_password' ) ) }</button></form>
					<button class="button" data-revoke="${ x.id }">${ esc( t( 'sign_out_everywhere' ) ) }</button>
					<button class="button" data-feed="${ x.id }">${ esc( t( 'revoke_calendar' ) ) }</button>
					<button class="button" data-toggle="${ x.id }" data-active="${ x.is_active ? 1 : 0 }">${ esc( x.is_active ? t( 'deactivate' ) : t( 'activate' ) ) }</button>
				</div></details>`,
			] ), t( 'no_teachers' ) ) }</div>
			<form class="am-card" id="am-new-teacher"><h2>${ esc( t( 'new_teacher' ) ) }</h2>
				<div class="am-row"><label>${ esc( t( 'first_name' ) ) }<input name="first_name" required maxlength="100"></label><label>${ esc( t( 'last_name' ) ) }<input name="last_name" required maxlength="100"></label></div>
				<div class="am-row"><label>${ esc( t( 'username' ) ) }<input name="username" required maxlength="60" autocomplete="off"></label><label>${ esc( t( 'password' ) ) }<input type="password" name="password" required minlength="10" autocomplete="new-password"></label><label>${ esc( t( 'language' ) ) }<select name="locale">${ langOptions( config.fallback_locale ) }</select></label></div>
				<p class="am-muted">${ esc( t( 'teacher_hint' ) ) }</p>
				<button class="button button-primary" type="submit">${ esc( t( 'save' ) ) }</button>
			</form>`
		);
		root.querySelectorAll( '[data-locale]' ).forEach( ( sel ) => sel.addEventListener( 'change', () => run( async () => {
			await api( `/admin/teachers/${ sel.dataset.locale }`, 'PATCH', { locale: sel.value } );
			notice( t( 'saved' ) );
		} ) ) );
		onSubmit( '.am-password', async ( data, form ) => {
			await api( `/admin/teachers/${ form.dataset.id }/password`, 'POST', data );
			form.reset();
			notice( t( 'saved' ) );
		} );
		onClick( '[data-revoke]', async ( d ) => {
			await api( `/admin/teachers/${ d.revoke }/sessions/revoke`, 'POST', {} );
			notice( t( 'saved' ) );
		} );
		onClick( '[data-feed]', async ( d ) => {
			await api( `/admin/teachers/${ d.feed }/calendar-feed/revoke`, 'POST', {} );
			notice( t( 'saved' ) );
		} );
		onClick( '[data-toggle]', async ( d ) => {
			if ( d.active === '1' && ! window.confirm( t( 'deactivate_confirm' ) ) ) {
				return;
			}
			await api( `/admin/teachers/${ d.toggle }`, 'PATCH', { is_active: d.active !== '1' } );
			screens.teachers();
		} );
		onSubmit( '#am-new-teacher', async ( data ) => {
			await api( '/admin/teachers', 'POST', data );
			notice( t( 'saved' ) );
			screens.teachers();
		} );
	};

	// ---------- Holidays (Prázdniny a svátky) ----------

	screens.holidays = async () => {
		loading();
		const days = await api( `/admin/no-teaching-days?from=${ addDays( config.today, -365 ) }&to=${ addDays( config.today, 730 ) }` );
		page(
			t( 'menu_holidays' ),
			t( 'holidays_sub', config.region ),
			`<div class="am-card">${ table( [ t( 'name' ), t( 'kind' ), t( 'date_from' ), t( 'date_to' ), '' ], days.map( ( d ) => [
				esc( d.name ), esc( t( 'kind_' + d.kind ) ), esc( fullDate( d.date_from ) ), esc( fullDate( d.date_to ) ),
				`<button class="button-link am-danger" data-delete="${ d.id }">${ esc( t( 'delete' ) ) }</button>`,
			] ), t( 'no_holidays' ) ) }</div>
			<form class="am-card" id="am-holiday"><h2>${ esc( t( 'new_holiday' ) ) }</h2>
				<div class="am-row"><label>${ esc( t( 'name' ) ) }<input name="name" required maxlength="100"></label>
				<label>${ esc( t( 'kind' ) ) }<select name="kind">${ [ 'public_holiday', 'school_vacation', 'closure' ].map( ( k ) => `<option value="${ k }">${ esc( t( 'kind_' + k ) ) }</option>` ).join( '' ) }</select></label>
				<label>${ esc( t( 'date_from' ) ) }<input type="date" name="date_from" required></label><label>${ esc( t( 'date_to' ) ) }<input type="date" name="date_to"></label></div>
				<p class="am-muted">${ esc( t( 'holiday_hint' ) ) }</p>
				<button class="button button-primary" type="submit">${ esc( t( 'save' ) ) }</button>
			</form>`
		);
		onSubmit( '#am-holiday', async ( data ) => {
			await api( '/admin/no-teaching-days', 'POST', { ...data, date_to: data.date_to || data.date_from } );
			notice( t( 'saved' ) );
			screens.holidays();
		} );
		onClick( '[data-delete]', async ( d ) => {
			if ( window.confirm( t( 'delete_confirm' ) ) ) {
				await api( `/admin/no-teaching-days/${ d.delete }`, 'DELETE' );
				screens.holidays();
			}
		} );
	};

	// ---------- Settings (Nastavení): settings, semesters, audit log ----------

	screens.settings = async () => {
		loading();
		const [ s, semesters, audit ] = await Promise.all( [ api( '/admin/settings' ), api( '/admin/semesters' ), api( `/admin/audit-log?page=${ state.auditPage }` ) ] );
		page(
			t( 'menu_settings' ),
			'',
			`<div class="am-grid">
				<form class="am-card" id="am-settings"><h2>${ esc( t( 'general' ) ) }</h2>
					<label>${ esc( t( 'region_code' ) ) }<input name="region_code" value="${ esc( s.region_code ) }" pattern="[A-Z]{2}(-[A-Z0-9]{1,3})?" required></label>
					<label>${ esc( t( 'currency' ) ) }<input name="currency" value="${ esc( s.currency ) }" pattern="[A-Z]{3}" required></label>
					<label>${ esc( t( 'horizon_months' ) ) }<input type="number" name="generation_horizon_months" min="1" max="24" value="${ esc( s.generation_horizon_months ) }"></label>
					<label>${ esc( t( 'session_days' ) ) }<input type="number" name="session_days" min="1" max="${ esc( s.session_max_days ) }" value="${ esc( s.session_days ) }"></label>
					<label>${ esc( t( 'fallback_locale' ) ) }<select name="fallback_locale">${ Object.entries( config.locales ).map( ( [ code, name ] ) => `<option value="${ esc( code ) }"${ code === s.fallback_locale ? ' selected' : '' }>${ esc( name ) }</option>` ).join( '' ) }</select></label>
					<label class="am-check"><input type="checkbox" name="notify_admin_email"${ s.notify_admin_email ? ' checked' : '' }> ${ esc( t( 'notify_admin_email' ) ) }</label>
					<label class="am-check"><input type="checkbox" name="ics_show_cancelled"${ s.ics_show_cancelled ? ' checked' : '' }> ${ esc( t( 'ics_show_cancelled' ) ) }</label>
					<p class="am-muted">${ esc( t( 'app_link', config.app_url ) ) }</p>
					<button class="button button-primary" type="submit">${ esc( t( 'save' ) ) }</button>
				</form>
				<div class="am-card"><h2>${ esc( t( 'semesters' ) ) }</h2><p class="am-muted">${ esc( t( 'semesters_hint' ) ) }</p>
					${ table( [ t( 'school_year' ), t( 'name' ), t( 'date_from' ), t( 'date_to' ) ], semesters.map( ( x ) => [ esc( x.school_year ), esc( x.name ), esc( fullDate( x.date_from ) ), esc( fullDate( x.date_to ) ) ] ), t( 'no_semester' ) ) }
					<form id="am-semester"><div class="am-row"><label>${ esc( t( 'school_year' ) ) }<input name="school_year" placeholder="2026/27" required></label><label>${ esc( t( 'name' ) ) }<input name="name" required maxlength="50"></label></div>
					<div class="am-row"><label>${ esc( t( 'date_from' ) ) }<input type="date" name="date_from" required></label><label>${ esc( t( 'date_to' ) ) }<input type="date" name="date_to" required></label></div>
					<button class="button button-primary" type="submit">${ esc( t( 'add_semester' ) ) }</button></form>
				</div>
			</div>
			<div class="am-card"><h2>${ esc( t( 'audit_log' ) ) }</h2>${ table( [ t( 'when' ), t( 'who' ), t( 'action' ), t( 'record' ), t( 'details' ) ], audit.map( ( a ) => [
				esc( new Date( a.created_at.replace( ' ', 'T' ) + 'Z' ).toLocaleString( lang() ) ),
				esc( a.actor_type + ( a.actor_id ? ' #' + a.actor_id : '' ) ),
				`<code>${ esc( a.action ) }</code>`,
				esc( a.entity_type + ( a.entity_id ? ' #' + a.entity_id : '' ) ),
				a.metadata ? `<details><summary>${ esc( t( 'show' ) ) }</summary><pre>${ esc( JSON.stringify( a.metadata, null, 1 ) ) }</pre></details>` : '',
			] ) ) }
				<div class="am-nav">${ state.auditPage > 1 ? '<button class="button" data-audit="-1">‹</button>' : '' }${ audit.length === 50 ? '<button class="button" data-audit="1">›</button>' : '' }</div>
			</div>`
		);
		onSubmit( '#am-settings', async ( data ) => {
			await api( '/admin/settings', 'PATCH', { ...data, generation_horizon_months: Number( data.generation_horizon_months ), session_days: Number( data.session_days ) } );
			notice( t( 'saved' ) );
		} );
		onSubmit( '#am-semester', async ( data ) => {
			await api( '/admin/semesters', 'POST', data );
			notice( t( 'saved' ) );
			screens.settings();
		} );
		onClick( '[data-audit]', ( d ) => {
			state.auditPage = Math.max( 1, state.auditPage + Number( d.audit ) );
			screens.settings();
		} );
	};

	run( () => ( screens[ root.dataset.screen ] || screens.overview )() );
} )();
