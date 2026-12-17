/**
 * Academy Manager — teacher PWA (no build step, no dependencies).
 *
 * Talks only to /wp-json/academy-manager/v1 with the session cookie; writes send the X-AM-CSRF header.
 * All texts come from the server (gettext) via /i18n/{locale}; user data is always HTML-escaped.
 */
( () => {
	'use strict';

	const config = window.AM_CONFIG;
	const root = document.getElementById( 'app' );
	const state = { me: null, csrf: '', strings: {}, locale: config.fallback, reasons: null, weekOffset: 0 };

	// ---------- helpers ----------

	const esc = ( value ) => String( value ?? '' ).replace( /[&<>"']/g, ( c ) => ( { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[ c ] ) );

	const t = ( key, ...args ) => {
		let text = ( state.strings[ key ] ?? key ).replace( /%(\d)\$s/g, ( m, n ) => String( args[ n - 1 ] ?? '' ) );
		args.forEach( ( arg ) => {
			text = text.replace( /%s/, arg );
		} );
		return text;
	};

	const pad = ( n ) => String( n ).padStart( 2, '0' );
	const isoDate = ( d ) => `${ d.getFullYear() }-${ pad( d.getMonth() + 1 ) }-${ pad( d.getDate() ) }`;
	const today = () => isoDate( new Date() );
	const nowStamp = () => {
		const d = new Date();
		return `${ isoDate( d ) } ${ pad( d.getHours() ) }:${ pad( d.getMinutes() ) }`;
	};
	const parseDate = ( ymd ) => {
		const [ y, m, d ] = ymd.split( '-' ).map( Number );
		return new Date( y, m - 1, d );
	};
	const addDays = ( ymd, days ) => {
		const d = parseDate( ymd );
		d.setDate( d.getDate() + days );
		return isoDate( d );
	};
	const lang = () => state.locale.replace( '_', '-' );
	const fmt = ( ymd, options ) => new Intl.DateTimeFormat( lang(), options ).format( parseDate( ymd ) );
	const capitalize = ( s ) => s.charAt( 0 ).toUpperCase() + s.slice( 1 );
	const longDate = ( ymd ) => capitalize( fmt( ymd, { weekday: 'long', day: 'numeric', month: 'long' } ) );
	const shortDate = ( ymd ) => fmt( ymd, { day: 'numeric', month: 'numeric' } );
	const studentName = ( s ) => `${ s.first_name } ${ s.last_name ? s.last_name.charAt( 0 ) + '.' : '' }`.trim();

	const toast = ( message, isError = false ) => {
		const el = document.createElement( 'div' );
		el.className = 'toast' + ( isError ? ' error' : '' );
		el.setAttribute( 'role', isError ? 'alert' : 'status' );
		el.textContent = message;
		document.body.appendChild( el );
		setTimeout( () => el.remove(), 3500 );
	};

	class ApiError extends Error {
		constructor( message, status, code ) {
			super( message );
			this.status = status;
			this.code = code;
		}
	}

	const api = async ( path, method = 'GET', body ) => {
		const headers = { Accept: 'application/json' };
		if ( body !== undefined ) {
			headers[ 'Content-Type' ] = 'application/json';
		}
		if ( method !== 'GET' && state.csrf ) {
			headers[ 'X-AM-CSRF' ] = state.csrf;
		}
		let response;
		try {
			response = await fetch( config.api + path, {
				method,
				headers,
				credentials: 'same-origin',
				cache: 'no-store',
				body: body === undefined ? undefined : JSON.stringify( body ),
			} );
		} catch ( e ) {
			throw new ApiError( t( 'error_offline' ), 0, 'offline' );
		}
		const data = await response.json().catch( () => null );
		if ( ! response.ok ) {
			throw new ApiError( data?.message || t( 'error_generic' ), response.status, data?.code );
		}
		return data;
	};

	const loadStrings = async ( locale ) => {
		const data = await api( '/i18n/' + encodeURIComponent( locale ) );
		state.strings = data.strings;
		state.locale = data.locale;
		document.documentElement.lang = data.locale.slice( 0, 2 );
	};

	const browserLocale = () => {
		const wanted = ( navigator.languages || [ navigator.language ] ).map( ( l ) => String( l ).slice( 0, 2 ).toLowerCase() );
		const supported = Object.keys( config.locales );
		for ( const code of wanted ) {
			const match = supported.find( ( l ) => l.slice( 0, 2 ) === code );
			if ( match ) {
				return match;
			}
		}
		return config.fallback;
	};

	const go = ( hash ) => {
		if ( location.hash === hash ) {
			render();
		} else {
			location.hash = hash;
		}
	};

	/** Runs an action; 401 sends the teacher to login, other errors become a toast. */
	const guard = async ( fn ) => {
		try {
			return await fn();
		} catch ( e ) {
			if ( e.status === 401 ) {
				state.me = null;
				go( '#/login' );
			} else {
				toast( e.message || t( 'error_generic' ), true );
			}
			return undefined;
		}
	};

	// ---------- pieces ----------

	const nav = ( active ) => {
		const items = [
			[ 'today', 'nav_today' ],
			[ 'week', 'nav_week' ],
			[ 'substitute', 'nav_substitute' ],
			[ 'calendar', 'nav_calendar' ],
			[ 'profile', 'nav_profile' ],
		];
		return `<nav class="tabs" aria-label="${ esc( t( 'nav_today' ) ) }">${ items
			.map( ( [ route, key ] ) => `<a href="#/${ route }"${ route === active ? ' aria-current="page"' : '' }>${ esc( t( key ) ) }</a>` )
			.join( '' ) }</nav>`;
	};

	const lessonState = ( lesson ) => {
		const start = `${ lesson.date } ${ lesson.start_time }`;
		const end = `${ lesson.date } ${ lesson.end_time }`;
		const now = nowStamp();
		if ( lesson.status === 'completed' ) {
			return { badge: [ 'green', t( 'status_completed' ) ], canMark: false, current: false };
		}
		if ( lesson.status === 'not_attended' ) {
			return { badge: [ 'orange', t( 'status_not_attended' ) ], canMark: false, current: false };
		}
		if ( lesson.status === 'cancelled' ) {
			return { badge: [ 'red', t( 'status_cancelled' ) ], canMark: false, current: false };
		}
		if ( start <= now && now < end ) {
			return { badge: [ 'blue', t( 'status_now' ) ], canMark: true, current: true };
		}
		if ( end <= now ) {
			return { badge: [ 'orange', t( 'status_to_mark' ) ], canMark: true, current: false };
		}
		return { badge: [ '', t( 'status_scheduled' ) ], canMark: false, current: false };
	};

	/** A request can only be filed for my own scheduled lesson that has not started yet. */
	const canAsk = ( lesson ) => lesson.status === 'scheduled' && `${ lesson.date } ${ lesson.start_time }` > nowStamp();

	const markButtons = ( lesson ) => `<div class="actions">
		<button type="button" class="btn primary" data-taught="${ lesson.id }">${ esc( t( 'taught' ) ) }</button>
		<a class="btn" href="#/absence/${ lesson.id }">${ esc( t( 'not_taught' ) ) }</a>
	</div>`;

	const lessonCard = ( lesson, { withButtons = true } = {} ) => {
		const s = lessonState( lesson );
		const tags = [ lesson.is_trial ? t( 'trial' ) : '', lesson.is_makeup ? t( 'makeup' ) : '', lesson.is_substitution ? t( 'nav_substitute' ) : '' ].filter( Boolean ).join( ' · ' );
		return `<div class="card${ s.current ? ' current' : '' }">
			<a class="row" href="#/lesson/${ lesson.id }" style="color:inherit;text-decoration:none">
				<div>
					<div class="time">${ esc( lesson.start_time ) }–${ esc( lesson.end_time ) }${ tags ? ' · ' + esc( tags ) : '' }</div>
					<div class="name">${ esc( studentName( lesson.student ) ) }</div>
				</div>
				<span class="badge ${ s.badge[ 0 ] }">${ esc( s.badge[ 1 ] ) }</span>
			</a>
			${ withButtons && s.canMark ? markButtons( lesson ) : '' }
		</div>`;
	};

	const bindTaught = () => {
		root.querySelectorAll( '[data-taught]' ).forEach( ( button ) => {
			button.addEventListener( 'click', () => guard( async () => {
				button.disabled = true;
				const id = button.dataset.taught;
				await api( `/me/lessons/${ id }/attendance`, 'POST', { status: 'completed' } ).finally( () => {
					button.disabled = false;
				} );
				go( `#/done/${ id }` );
			} ) );
		} );
	};

	const show = ( html ) => {
		root.innerHTML = html;
		root.querySelector( 'h1' )?.setAttribute( 'tabindex', '-1' );
		root.querySelector( 'h1' )?.focus( { preventScroll: true } );
		window.scrollTo( 0, 0 );
	};

	const loading = () => {
		root.innerHTML = `<div class="loading">…</div>`;
	};

	// ---------- screens ----------

	const screens = {};

	screens.login = async () => {
		show( `<form class="screen" id="login" novalidate>
			<div class="brand" aria-hidden="true">A</div>
			<h1>${ esc( t( 'login_title' ) ) }</h1>
			<div class="eyebrow">${ esc( t( 'login_subtitle' ) ) }</div>
			<label class="field">${ esc( t( 'username' ) ) }<input type="text" name="username" autocomplete="username" autocapitalize="none" required></label>
			<label class="field">${ esc( t( 'password' ) ) }<input type="password" name="password" autocomplete="current-password" required></label>
			<button class="btn primary" type="submit">${ esc( t( 'sign_in' ) ) }</button>
			<p class="hint">${ esc( t( 'login_hint' ) ) }</p>
		</form>` );
		const form = root.querySelector( '#login' );
		form.addEventListener( 'submit', ( event ) => {
			event.preventDefault();
			guard( async () => {
				const button = form.querySelector( 'button' );
				button.disabled = true;
				try {
					const data = await api( '/auth/login', 'POST', { username: form.username.value.trim(), password: form.password.value } );
					state.me = data.teacher;
					state.csrf = data.csrf_token;
					state.reasons = null;
					await loadStrings( data.teacher.locale );
					go( '#/today' );
				} finally {
					button.disabled = false;
				}
			} );
		} );
	};

	screens.today = async () => {
		loading();
		const day = today();
		const [ lessons, notes ] = await Promise.all( [ api( `/me/lessons?from=${ day }&to=${ day }` ), api( '/me/notifications' ) ] );
		show( `<div class="screen with-nav">
			<div class="eyebrow">${ esc( longDate( day ) ) }</div>
			<h1>${ esc( t( 'hello', state.me.first_name ) ) }</h1>
			${ notes.unread ? `<a class="card" href="#/notifications"><div class="row"><div class="name" style="font-size:16px">${ esc( t( 'new_notifications', notes.unread ) ) }</div><span class="badge blue">${ notes.unread }</span></div></a>` : '' }
			${ lessons.length ? lessons.map( ( l ) => lessonCard( l ) ).join( '' ) : `<p class="empty">${ esc( t( 'no_lessons_today' ) ) }</p>` }
			<a class="link" href="#/substitute">${ esc( t( 'cannot_teach' ) ) }</a>
		</div>${ nav( 'today' ) }` );
		bindTaught();
	};

	screens.week = async () => {
		loading();
		const base = parseDate( today() );
		const monday = addDays( today(), -( ( base.getDay() + 6 ) % 7 ) + state.weekOffset * 7 );
		const sunday = addDays( monday, 6 );
		const lessons = await api( `/me/lessons?from=${ monday }&to=${ sunday }` );
		const days = {};
		lessons.forEach( ( l ) => {
			( days[ l.date ] = days[ l.date ] || [] ).push( l );
		} );
		const range = new Intl.DateTimeFormat( lang(), { day: 'numeric', month: 'long' } ).formatRange( parseDate( monday ), parseDate( sunday ) );
		show( `<div class="screen with-nav">
			<div class="row">
				<div>
					<h1>${ esc( t( 'my_week' ) ) }</h1>
					<div class="eyebrow">${ esc( range ) } · ${ esc( t( 'lessons_count', String( lessons.length ) ) ) }</div>
				</div>
				<div class="week-nav">
					<button type="button" data-week="-1" aria-label="${ esc( t( 'previous_week' ) ) }">‹</button>
					<button type="button" data-week="1" aria-label="${ esc( t( 'next_week' ) ) }">›</button>
				</div>
			</div>
			${ Object.keys( days ).length ? Object.keys( days ).sort().map( ( day ) => `
				<h2 class="section-title">${ day === today() ? esc( t( 'today' ) ) + ' · ' : '' }${ esc( fmt( day, { weekday: 'long' } ) ) } ${ esc( shortDate( day ) ) }</h2>
				${ days[ day ].map( ( l ) => lessonCard( l, { withButtons: false } ) ).join( '' ) }` ).join( '' ) : `<p class="empty">${ esc( t( 'no_lessons_week' ) ) }</p>` }
		</div>${ nav( 'week' ) }` );
		root.querySelectorAll( '[data-week]' ).forEach( ( b ) => b.addEventListener( 'click', () => {
			state.weekOffset += Number( b.dataset.week );
			render();
		} ) );
	};

	screens.lesson = async ( id ) => {
		loading();
		const lesson = await api( `/me/lessons/${ id }` );
		const s = lessonState( lesson );
		const previous = lesson.previous_notes?.[ 0 ];
		show( `<div class="screen with-nav">
			<button type="button" class="back" data-back>‹ ${ esc( t( 'back' ) ) }</button>
			<h1>${ esc( t( 'lesson_detail' ) ) }</h1>
			<div class="card">
				<div class="row">
					<div class="name">${ esc( studentName( lesson.student ) ) }</div>
					<span class="badge ${ s.badge[ 0 ] }">${ esc( s.badge[ 1 ] ) }</span>
				</div>
				<div class="time">${ esc( longDate( lesson.date ) ) } · ${ esc( lesson.start_time ) }–${ esc( lesson.end_time ) } · ${ esc( t( 'mode_' + lesson.student.mode ) ) }</div>
			</div>
			${ previous ? `<h2 class="section-title">${ esc( t( 'previous_note' ) ) }</h2>
			<div class="card"><div class="time">${ esc( shortDate( previous.date ) ) }</div><div class="note-quote">${ esc( previous.body ) }</div></div>` : '' }
			${ lesson.note ? `<h2 class="section-title">${ esc( t( 'this_lesson_note' ) ) }</h2><div class="card"><div class="note-quote">${ esc( lesson.note ) }</div></div>` : '' }
			${ s.canMark ? markButtons( lesson ) : '' }
			${ ( lesson.requests || [] ).some( ( r ) => r.status === 'requested' ) ? `<p class="hint center">${ esc( t( 'request_pending' ) ) }</p>` : '' }
			<a class="btn small" href="#/notes/${ lesson.id }">${ esc( t( lesson.note ? 'edit_note' : 'add_note' ) ) }</a>
			${ canAsk( lesson ) && ! ( lesson.requests || [] ).some( ( r ) => r.status === 'requested' ) ? `<a class="link" href="#/ask/${ lesson.id }">${ esc( t( 'cannot_teach' ) ) }</a>` : '' }
		</div>${ nav( '' ) }` );
		bindTaught();
	};

	screens.absence = async ( id ) => {
		loading();
		const [ lesson, reasons ] = await Promise.all( [
			api( `/me/lessons/${ id }` ),
			state.reasons ? Promise.resolve( state.reasons ) : api( '/me/cancellation-reasons' ),
		] );
		state.reasons = reasons;
		const usable = reasons.filter( ( r ) => r.applies_to === 'not_attended' || r.applies_to === 'both' );
		show( `<form class="screen" id="absence" novalidate>
			<button type="button" class="back" data-back>‹ ${ esc( t( 'back' ) ) }</button>
			<h1>${ esc( t( 'why_not_taught' ) ) }</h1>
			<div class="eyebrow">${ esc( studentName( lesson.student ) ) } · ${ esc( longDate( lesson.date ) ) } ${ esc( lesson.start_time ) }–${ esc( lesson.end_time ) }</div>
			<fieldset style="border:0;padding:0;margin:0;display:flex;flex-direction:column;gap:10px">
				<legend class="sr-only" style="position:absolute;left:-9999px">${ esc( t( 'why_not_taught' ) ) }</legend>
				${ usable.map( ( r ) => `<label class="choice"><input type="radio" name="reason" value="${ esc( r.code ) }"${ r.code === lesson.reason ? ' checked' : '' }> ${ esc( r.label ) }</label>` ).join( '' ) }
			</fieldset>
			<label class="field">${ esc( t( 'note_optional' ) ) }<textarea name="note" maxlength="2000">${ esc( lesson.note ) }</textarea></label>
			<button class="btn primary" type="submit">${ esc( t( 'save' ) ) }</button>
			<p class="hint">${ esc( t( 'attendance_hint' ) ) }</p>
		</form>` );
		const form = root.querySelector( '#absence' );
		form.addEventListener( 'submit', ( event ) => {
			event.preventDefault();
			const reason = form.querySelector( 'input[name="reason"]:checked' )?.value;
			if ( ! reason ) {
				toast( t( 'choose_reason' ), true );
				return;
			}
			guard( async () => {
				form.querySelector( 'button[type="submit"]' ).disabled = true;
				try {
					await api( `/me/lessons/${ id }/attendance`, 'POST', { status: 'not_attended', reason } );
					if ( form.note.value.trim() !== ( lesson.note || '' ) ) {
						await api( `/me/lessons/${ id }/note`, 'PUT', { body: form.note.value } );
					}
					toast( t( 'saved' ) );
					go( '#/today' );
				} finally {
					form.querySelector( 'button[type="submit"]' ).disabled = false;
				}
			} );
		} );
	};

	screens.done = async ( id ) => {
		loading();
		const lesson = await api( `/me/lessons/${ id }` );
		show( `<form class="screen" id="done" novalidate>
			<div class="done-icon" aria-hidden="true">✓</div>
			<h1 class="center">${ esc( t( 'recorded' ) ) }</h1>
			<div class="eyebrow center">${ esc( studentName( lesson.student ) ) } · ${ esc( lesson.start_time ) }–${ esc( lesson.end_time ) } · ${ esc( t( 'status_completed' ) ) }</div>
			<label class="field">${ esc( t( 'lesson_note_optional' ) ) }<textarea name="note" maxlength="2000">${ esc( lesson.note ) }</textarea></label>
			<button class="btn primary" type="submit">${ esc( t( 'back_to_today' ) ) }</button>
			<p class="hint">${ esc( t( 'done_hint' ) ) }</p>
		</form>` );
		const form = root.querySelector( '#done' );
		form.addEventListener( 'submit', ( event ) => {
			event.preventDefault();
			guard( async () => {
				if ( form.note.value.trim() !== ( lesson.note || '' ) ) {
					await api( `/me/lessons/${ id }/note`, 'PUT', { body: form.note.value } );
				}
				go( '#/today' );
			} );
		} );
	};

	screens.notes = async ( id ) => {
		loading();
		const lesson = await api( `/me/lessons/${ id }` );
		show( `<form class="screen" id="notes" novalidate>
			<button type="button" class="back" data-back>‹ ${ esc( t( 'back' ) ) }</button>
			<h1>${ esc( t( 'notes' ) ) }</h1>
			<div class="eyebrow">${ esc( studentName( lesson.student ) ) } · ${ esc( longDate( lesson.date ) ) }</div>
			<label class="field">${ esc( t( 'this_lesson_note' ) ) }<textarea name="note" maxlength="2000">${ esc( lesson.note ) }</textarea></label>
			<button class="btn primary" type="submit">${ esc( t( 'save_note' ) ) }</button>
			${ lesson.previous_notes?.length ? `<h2 class="section-title">${ esc( t( 'previous_notes' ) ) }</h2>
				${ lesson.previous_notes.map( ( n ) => `<div class="card"><div class="time">${ esc( shortDate( n.date ) ) }</div><div class="note-quote">${ esc( n.body ) }</div></div>` ).join( '' ) }` : '' }
			<p class="hint">${ esc( t( 'notes_hint' ) ) }</p>
		</form>` );
		const form = root.querySelector( '#notes' );
		form.addEventListener( 'submit', ( event ) => {
			event.preventDefault();
			guard( async () => {
				await api( `/me/lessons/${ id }/note`, 'PUT', { body: form.note.value } );
				toast( t( 'saved' ) );
				history.back();
			} );
		} );
	};

	screens.profile = async () => {
		const me = state.me;
		show( `<div class="screen with-nav">
			<h1>${ esc( t( 'profile' ) ) }</h1>
			<div class="card"><div class="row" style="justify-content:flex-start;gap:14px">
				<div class="avatar" aria-hidden="true">${ esc( me.first_name.charAt( 0 ) ) }</div>
				<div><div class="name">${ esc( me.first_name ) } ${ esc( me.last_name ) }</div><div class="time">${ esc( t( 'user_label', me.username ) ) }</div></div>
			</div></div>
			<h2 class="section-title">${ esc( t( 'app_language' ) ) }</h2>
			<div class="chips">${ Object.entries( config.locales ).map( ( [ code, name ] ) => `<button type="button" class="chip" data-locale="${ esc( code ) }" aria-pressed="${ code === state.locale }" lang="${ esc( code.slice( 0, 2 ) ) }">${ esc( name ) }</button>` ).join( '' ) }</div>
			<a class="card" href="#/hours"><div class="row"><div class="name" style="font-size:16px">${ esc( t( 'my_hours' ) ) }</div><span class="link">${ esc( t( 'open' ) ) } ›</span></div></a>
			<a class="card" href="#/students"><div class="row"><div class="name" style="font-size:16px">${ esc( t( 'my_students' ) ) }</div><span class="link">${ esc( t( 'open' ) ) } ›</span></div></a>
			<a class="card" href="#/calendar"><div class="row"><div class="name" style="font-size:16px">${ esc( t( 'calendar_title' ) ) }</div><span class="link">${ esc( t( 'open' ) ) } ›</span></div></a>
			<form class="card" id="password" novalidate>
				<div class="name" style="font-size:16px">${ esc( t( 'change_password' ) ) }</div>
				<label class="field">${ esc( t( 'current_password' ) ) }<input type="password" name="current" autocomplete="current-password"></label>
				<label class="field">${ esc( t( 'new_password' ) ) }<input type="password" name="next" autocomplete="new-password" minlength="10"></label>
				<button class="btn small" type="submit">${ esc( t( 'save' ) ) }</button>
			</form>
			<button type="button" class="btn" id="logout">${ esc( t( 'sign_out' ) ) }</button>
		</div>${ nav( 'profile' ) }` );

		root.querySelectorAll( '[data-locale]' ).forEach( ( b ) => b.addEventListener( 'click', () => guard( async () => {
			const data = await api( '/me', 'PATCH', { locale: b.dataset.locale } );
			state.me = data.teacher;
			state.reasons = null;
			await loadStrings( data.teacher.locale );
			render();
		} ) ) );

		const form = root.querySelector( '#password' );
		form.addEventListener( 'submit', ( event ) => {
			event.preventDefault();
			guard( async () => {
				await api( '/me', 'PATCH', { current_password: form.current.value, new_password: form.next.value } );
				form.reset();
				toast( t( 'password_changed' ) );
			} );
		} );

		root.querySelector( '#logout' ).addEventListener( 'click', () => guard( async () => {
			await api( '/auth/logout', 'POST' );
			state.me = null;
			state.csrf = '';
			go( '#/login' );
		} ) );
	};

	screens.students = async () => {
		loading();
		const students = await api( '/me/students' );
		show( `<div class="screen with-nav">
			<button type="button" class="back" data-back>‹ ${ esc( t( 'back' ) ) }</button>
			<h1>${ esc( t( 'my_students' ) ) }</h1>
			<p class="time">${ esc( t( 'makeups_semester' ) ) } · ${ esc( t( 'prepaid_lessons' ) ) }</p>
			${ students.map( ( s ) => {
				const m = s.status.makeups;
				const p = s.status.prepaid;
				const makeups = m ? t( m.exhausted ? 'makeups_exhausted' : 'makeups_used', m.used, m.total ) : t( 'by_agreement' );
				return `<div class="card"><div class="row"><div class="name">${ esc( studentName( s ) ) }</div><span class="badge">${ esc( t( 'mode_' + s.mode ) ) }</span></div>
					<div class="row"><span class="time">${ esc( t( 'makeups_semester' ) ) }</span><span class="${ m && m.exhausted ? 'badge red' : 'time' }">${ esc( makeups ) }</span></div>
					${ p ? `<div class="row"><span class="time">${ esc( t( 'prepaid_lessons' ) ) }</span><span class="${ p.low ? 'badge orange' : 'time' }">${ esc( t( 'prepaid_left', p.remaining, p.total ) ) }${ p.low ? ' · ' + esc( t( 'prepaid_low' ) ) : '' }</span></div>` : '' }
				</div>`;
			} ).join( '' ) }
			<p class="hint">${ esc( t( 'my_students_hint' ) ) } ${ esc( t( 'makeup_status_hint' ) ) }</p>
		</div>${ nav( 'profile' ) }` );
	};

	const requestBadge = {
		requested: 'orange',
		approved: 'green',
		rejected: 'red',
		cancelled: '',
	};

	screens.substitute = async () => {
		loading();
		const from = today();
		const [ lessons, requests ] = await Promise.all( [ api( `/me/lessons?from=${ from }&to=${ addDays( from, 13 ) }` ), api( '/me/requests' ) ] );
		const pending = requests.filter( ( r ) => r.status === 'requested' && r.lesson ).map( ( r ) => r.lesson.id );
		const upcoming = lessons.filter( ( l ) => canAsk( l ) && ! pending.includes( l.id ) );
		show( `<div class="screen with-nav">
			<h1>${ esc( t( 'substitute_title' ) ) }</h1>
			<h2 class="section-title">${ esc( t( 'upcoming_lessons' ) ) }</h2>
			${ upcoming.length ? upcoming.map( ( l ) => `<a class="card" href="#/ask/${ l.id }"><div class="row">
				<div><div class="time">${ esc( longDate( l.date ) ) } · ${ esc( l.start_time ) }–${ esc( l.end_time ) }</div><div class="name">${ esc( studentName( l.student ) ) }</div></div>
				<span class="link">›</span></div></a>` ).join( '' ) : `<p class="empty">${ esc( t( 'no_upcoming' ) ) }</p>` }
			<h2 class="section-title">${ esc( t( 'my_requests' ) ) }</h2>
			${ requests.length ? requests.map( ( r ) => `<div class="card">
				<div class="row">
					<div>
						<div class="time">${ esc( t( 'type_' + r.type ) ) }${ r.lesson ? ' · ' + esc( shortDate( r.lesson.date ) ) + ' ' + esc( r.lesson.start_time ) : '' }</div>
						<div class="name">${ esc( r.lesson ? studentName( r.lesson.student ) : r.message ) }</div>
					</div>
					<span class="badge ${ requestBadge[ r.status ] }">${ esc( t( 'request_' + r.status ) ) }</span>
				</div>
				${ r.assigned ? `<div class="time">${ esc( t( 'substitute_by', r.assigned ) ) }</div>` : '' }
				${ r.resolution_note ? `<div class="note-quote">${ esc( r.resolution_note ) }</div>` : '' }
				${ r.status === 'requested' ? `<button type="button" class="btn small" data-withdraw="${ r.id }">${ esc( t( 'withdraw' ) ) }</button>` : '' }
			</div>` ).join( '' ) : `<p class="empty">${ esc( t( 'no_requests' ) ) }</p>` }
		</div>${ nav( 'substitute' ) }` );
		root.querySelectorAll( '[data-withdraw]' ).forEach( ( b ) => b.addEventListener( 'click', () => guard( async () => {
			b.disabled = true;
			await api( `/me/requests/${ b.dataset.withdraw }/withdraw`, 'POST' );
			render();
		} ) ) );
	};

	screens.ask = async ( id ) => {
		loading();
		const [ lesson, colleagues ] = await Promise.all( [ api( `/me/lessons/${ id }` ), api( '/me/colleagues' ) ] );
		show( `<form class="screen" id="ask" novalidate>
			<button type="button" class="back" data-back>‹ ${ esc( t( 'back' ) ) }</button>
			<h1>${ esc( t( 'substitute_title' ) ) }</h1>
			<div class="eyebrow">${ esc( longDate( lesson.date ) ) } · ${ esc( lesson.start_time ) }–${ esc( lesson.end_time ) } · ${ esc( studentName( lesson.student ) ) }</div>
			<label class="choice"><input type="radio" name="type" value="substitution" checked> ${ esc( t( 'find_substitute' ) ) }</label>
			<label class="choice"><input type="radio" name="type" value="cancel_reschedule"> ${ esc( t( 'cancel_reschedule' ) ) }</label>
			<div id="proposal">
				<h2 class="section-title">${ esc( t( 'who_proposed' ) ) }</h2>
				<div class="chips" style="margin-top:8px">
					${ colleagues.map( ( c ) => `<button type="button" class="chip" data-colleague="${ c.id }" aria-pressed="false">${ esc( c.first_name ) }</button>` ).join( '' ) }
					<button type="button" class="chip" data-colleague="0" aria-pressed="true">${ esc( t( 'dont_know' ) ) }</button>
				</div>
			</div>
			<label class="field">${ esc( t( 'message_for_admin' ) ) }<textarea name="message" maxlength="2000"></textarea></label>
			<button class="btn primary" type="submit">${ esc( t( 'send_request' ) ) }</button>
			<p class="hint" id="ask-hint">${ esc( t( 'substitute_hint' ) ) }</p>
		</form>` );
		const form = root.querySelector( '#ask' );
		let proposed = 0;
		form.querySelectorAll( '[data-colleague]' ).forEach( ( chip ) => chip.addEventListener( 'click', () => {
			proposed = Number( chip.dataset.colleague );
			form.querySelectorAll( '[data-colleague]' ).forEach( ( c ) => c.setAttribute( 'aria-pressed', String( c === chip ) ) );
		} ) );
		form.querySelectorAll( 'input[name="type"]' ).forEach( ( radio ) => radio.addEventListener( 'change', () => {
			const substitution = form.type.value === 'substitution';
			form.querySelector( '#proposal' ).hidden = ! substitution;
			form.querySelector( '#ask-hint' ).textContent = t( substitution ? 'substitute_hint' : 'reschedule_hint' );
		} ) );
		form.addEventListener( 'submit', ( event ) => {
			event.preventDefault();
			guard( async () => {
				const button = form.querySelector( 'button[type="submit"]' );
				button.disabled = true;
				try {
					const type = form.type.value;
					await api( '/me/requests', 'POST', {
						type,
						lesson_id: Number( id ),
						proposed_teacher_id: type === 'substitution' ? proposed : 0,
						message: form.message.value,
					} );
					toast( t( 'request_sent' ) );
					go( '#/substitute' );
				} finally {
					button.disabled = false;
				}
			} );
		} );
	};
	screens.notifications = async () => {
		loading();
		const data = await api( '/me/notifications' );
		const weekday = ( n ) => capitalize( fmt( addDays( '2024-01-01', n - 1 ), { weekday: 'long' } ) );
		show( `<div class="screen with-nav">
			<button type="button" class="back" data-back>‹ ${ esc( t( 'back' ) ) }</button>
			<h1>${ esc( t( 'notifications' ) ) }</h1>
			${ data.items.length ? data.items.map( ( n ) => `<div class="card"${ n.read ? '' : ' style="border-color:var(--accent)"' }>
				<div class="name" style="font-size:16px">${ esc( n.title ) }</div>
				<div class="time">${ [ n.student, n.date ? shortDate( n.date ) : ( n.weekday ? weekday( n.weekday ) : '' ), n.time ].filter( Boolean ).map( esc ).join( ' · ' ) }</div>
				${ n.note ? `<p class="hint" style="margin:6px 0 0">${ esc( n.note ) }</p>` : '' }
			</div>` ).join( '' ) : `<p class="empty">${ esc( t( 'no_notifications' ) ) }</p>` }
		</div>${ nav( 'today' ) }` );
		if ( data.unread ) {
			await api( '/me/notifications/read', 'POST', {} );
		}
	};

	screens.calendar = async () => {
		loading();
		const feed = await api( '/me/calendar-feed' );
		const draw = ( f ) => {
			const webcal = f.url ? f.url.replace( /^https?:/, 'webcal:' ) : '';
			show( `<div class="screen with-nav">
				<h1>${ esc( t( 'calendar_title' ) ) }</h1>
				<div class="eyebrow">${ esc( t( 'calendar_subtitle' ) ) }</div>
				<div class="card">
					<div class="row"><div class="name" style="font-size:16px">${ esc( f.active ? t( 'feed_active' ) : t( 'feed_inactive' ) ) }</div>${ f.active ? `<span class="badge green">${ esc( t( 'status_active' ) ) }</span>` : '' }</div>
					${ f.url ? `<div class="actions"><a class="btn primary" href="${ esc( webcal ) }">${ esc( t( 'add_to_calendar' ) ) }</a><button type="button" class="btn" id="copy">${ esc( t( 'copy_link' ) ) }</button></div>` : `<div class="actions"><button type="button" class="btn primary" id="regenerate">${ esc( t( 'create_link' ) ) }</button></div>` }
				</div>
				${ f.url ? `<div class="card">
					<div class="name" style="font-size:16px">Apple</div><p class="hint">${ esc( t( 'ics_apple' ) ) }</p>
					<div class="name" style="font-size:16px">Google</div><p class="hint">${ esc( t( 'ics_google' ) ) }</p>
					<div class="name" style="font-size:16px">Outlook</div><p class="hint">${ esc( t( 'ics_outlook' ) ) }</p>
					<p class="hint">${ esc( t( 'ics_hint' ) ) }</p>
				</div>
				<button type="button" class="btn small" id="regenerate">${ esc( t( 'regenerate_link' ) ) }</button>
				<button type="button" class="btn small" id="revoke">${ esc( t( 'revoke_link' ) ) }</button>` : '' }
			</div>${ nav( 'calendar' ) }` );
			const copy = root.querySelector( '#copy' );
			if ( copy ) {
				copy.addEventListener( 'click', async () => {
					try {
						await navigator.clipboard.writeText( f.url );
						toast( t( 'link_copied' ) );
					} catch ( e ) {
						window.prompt( t( 'copy_link' ), f.url );
					}
				} );
			}
			const regenerate = root.querySelector( '#regenerate' );
			regenerate.addEventListener( 'click', () => guard( async () => {
				if ( f.active && ! window.confirm( t( 'regenerate_confirm' ) ) ) {
					return;
				}
				draw( await api( '/me/calendar-feed/regenerate', 'POST', {} ) );
			} ) );
			const revoke = root.querySelector( '#revoke' );
			if ( revoke ) {
				revoke.addEventListener( 'click', () => guard( async () => {
					if ( window.confirm( t( 'regenerate_confirm' ) ) ) {
						draw( await api( '/me/calendar-feed/revoke', 'POST', {} ) );
					}
				} ) );
			}
		};
		draw( feed );
	};

	const money = ( minor, currency ) => new Intl.NumberFormat( lang(), { style: 'currency', currency, maximumFractionDigits: minor % 100 ? 2 : 0 } ).format( minor / 100 );
	const duration = ( minutes ) => ( minutes >= 60 ? Math.floor( minutes / 60 ) + ' h ' : '' ) + ( minutes % 60 ? ( minutes % 60 ) + ' min' : '' );
	const addMonths = ( ym, n ) => {
		const d = new Date( Date.UTC( +ym.slice( 0, 4 ), +ym.slice( 5, 7 ) - 1 + n, 1 ) );
		return d.toISOString().slice( 0, 7 );
	};
	const hoursTag = ( l ) => {
		if ( l.type === 'paid_cancelled' ) return t( 'paid_cancelled' );
		if ( l.type === 'trial' ) return t( 'trial' );
		if ( l.type === 'makeup' ) return t( 'makeup' );
		if ( l.type === 'substitution' ) return l.substitute_for ? t( 'substitute_for', l.substitute_for ) : t( 'nav_substitute' );
		return '';
	};

	screens.hours = async ( month ) => {
		loading();
		const ym = /^\d{4}-\d{2}$/.test( month || '' ) ? month : today().slice( 0, 7 );
		const data = await api( `/me/hours?month=${ ym }` );
		const title = capitalize( new Intl.DateTimeFormat( lang(), { month: 'long', year: 'numeric' } ).format( parseDate( ym + '-01' ) ) );
		const cur = data.currency;
		const r = data.rate;
		show( `<div class="screen with-nav">
			<button type="button" class="back" data-back>‹ ${ esc( t( 'back' ) ) }</button>
			<div class="row">
				<div><h1>${ esc( t( 'my_hours' ) ) }</h1><div class="eyebrow">${ esc( title ) }</div></div>
				<div class="week-nav">
					<button type="button" data-month="${ addMonths( ym, -1 ) }" aria-label="${ esc( t( 'previous_month' ) ) }">‹</button>
					<button type="button" data-month="${ addMonths( ym, 1 ) }" aria-label="${ esc( t( 'next_month' ) ) }">›</button>
				</div>
			</div>
			<div class="stats">
				<div class="card"><div class="name">${ data.lines.length }</div><div class="time">${ esc( t( 'stat_lessons' ) ) }</div></div>
				<div class="card"><div class="name">${ esc( duration( data.minutes ) || '0 min' ) }</div><div class="time">${ esc( t( 'stat_time' ) ) }</div></div>
				<div class="card"><div class="name">${ esc( money( data.amount_minor, cur ) ) }</div><div class="time">${ esc( t( 'stat_total' ) ) }</div></div>
			</div>
			${ data.lines.length ? data.lines.map( ( l ) => `<div class="card"><div class="row">
				<div><div class="name">${ esc( studentName( l.student ) ) }</div>
				<div class="time">${ esc( capitalize( fmt( l.date, { weekday: 'short' } ) ) ) } ${ esc( shortDate( l.date ) ) } · ${ l.minutes } min${ hoursTag( l ) ? ' · ' + esc( hoursTag( l ) ) : '' }</div></div>
				<div class="name">${ esc( money( l.amount_minor, cur ) ) }</div>
			</div></div>` ).join( '' ) : `<p class="empty">${ esc( t( 'no_hours' ) ) }</p>` }
			${ data.lines.length ? `<div class="card"><div class="row"><div class="name">${ esc( t( 'total' ) ) }</div><div class="name">${ esc( money( data.amount_minor, cur ) ) }</div></div></div>` : '' }
			${ r ? `<p class="hint">${ esc( t( 'my_rates' ) ) } 30 min ${ esc( money( r.price_30_minor, cur ) ) } · 45 min ${ esc( money( r.price_45_minor, cur ) ) } · 60 min ${ esc( money( r.price_60_minor, cur ) ) } · ${ esc( t( 'trial' ) ) } ${ esc( money( r.price_trial_minor, cur ) ) }</p>` : '' }
		</div>${ nav( 'profile' ) }` );
		root.querySelectorAll( '[data-month]' ).forEach( ( b ) => b.addEventListener( 'click', () => go( '#/hours/' + b.dataset.month ) ) );
	};

	// ---------- router ----------

	const render = async () => {
		const [ name, id ] = location.hash.replace( /^#\/?/, '' ).split( '/' );
		if ( ! state.me && name !== 'login' ) {
			go( '#/login' );
			return;
		}
		if ( state.me && name === 'login' ) {
			go( '#/today' );
			return;
		}
		const screen = screens[ name ] || screens.today;
		await guard( () => screen( id ) );
	};

	root.addEventListener( 'click', ( event ) => {
		if ( event.target.closest( '[data-back]' ) ) {
			history.length > 1 ? history.back() : go( '#/today' );
		}
	} );

	window.addEventListener( 'hashchange', render );

	const boot = async () => {
		loading();
		try {
			const data = await api( '/me' );
			state.me = data.teacher;
			state.csrf = data.csrf_token;
			await loadStrings( data.teacher.locale );
		} catch ( e ) {
			await loadStrings( browserLocale() ).catch( () => {} );
		}
		render();
	};

	if ( config.sw && 'serviceWorker' in navigator ) {
		navigator.serviceWorker.register( config.sw ).catch( () => {} );
	}

	boot();
} )();
