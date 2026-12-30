/**
 * The few drawn marks of the screen. All decorative: the words beside them
 * carry the meaning.
 */

export const External = ( { size = 14 } ) => (
	<svg
		className="mw-ext"
		width={ size }
		height={ size }
		viewBox="0 0 16 16"
		fill="none"
		stroke="currentColor"
		strokeWidth="1.8"
		strokeLinecap="round"
		strokeLinejoin="round"
		aria-hidden="true"
		focusable="false"
	>
		<path d="M7 3H3v10h10V9M10 3h3v3M13 3L7.5 8.5" />
	</svg>
);

export const Done = ( { size = 20 } ) => (
	<svg
		className="mw-tick"
		width={ size }
		height={ size }
		viewBox="0 0 20 20"
		aria-hidden="true"
		focusable="false"
	>
		<circle cx="10" cy="10" r="10" fill="#15803D" />
		<path
			d="M5.6 10.2l2.9 2.9 5.9-6"
			fill="none"
			stroke="#fff"
			strokeWidth="2.2"
			strokeLinecap="round"
			strokeLinejoin="round"
		/>
	</svg>
);

export const Pending = ( { size = 20 } ) => (
	<svg
		className="mw-todo"
		width={ size }
		height={ size }
		viewBox="0 0 20 20"
		aria-hidden="true"
		focusable="false"
	>
		<circle
			cx="10"
			cy="10"
			r="8.6"
			fill="none"
			stroke="#7B57F5"
			strokeWidth="2.4"
			strokeDasharray="3.4 3"
		/>
	</svg>
);

/**
 * The three small pictures of "how it works", drawn as in the board.
 * @param root0
 * @param root0.kind
 */
export const HowPicture = ( { kind } ) => {
	const box = { fill: '#fff', stroke: '#DDE0E3', strokeWidth: 2 };
	return (
		<svg
			width="150"
			height="84"
			viewBox="0 0 150 84"
			aria-hidden="true"
			focusable="false"
		>
			{ kind === 1 && (
				<>
					<rect
						x="4"
						y="14"
						width="56"
						height="56"
						rx="10"
						fill="#1d2327"
					/>
					<rect
						x="14"
						y="28"
						width="26"
						height="6"
						rx="3"
						fill="#50575e"
					/>
					<rect
						x="14"
						y="40"
						width="36"
						height="8"
						rx="3"
						fill="#2271b1"
					/>
					<rect
						x="14"
						y="54"
						width="22"
						height="6"
						rx="3"
						fill="#50575e"
					/>
					<path
						d="M62 42h26"
						stroke="#24134D"
						strokeWidth="8"
						strokeLinecap="round"
					/>
					<rect
						x="90"
						y="14"
						width="56"
						height="56"
						rx="10"
						fill="#24134D"
					/>
					<g transform="translate(99 23) scale(1.9)">
						<ellipse
							cx="5.4"
							cy="5.6"
							rx="3.2"
							ry="3.6"
							transform="rotate(-20 5.4 5.6)"
							fill="#fff"
						/>
						<ellipse
							cx="14.6"
							cy="5.6"
							rx="3.2"
							ry="3.6"
							transform="rotate(20 14.6 5.6)"
							fill="#fff"
						/>
						<path
							d="M10 5c4.4 0 6.4 4 6.4 7.6 0 3.8-2.8 5.4-6.4 5.4s-6.4-1.6-6.4-5.4C3.6 9 5.6 5 10 5z"
							fill="#fff"
						/>
						<circle cx="7.7" cy="11.6" r="1.5" fill="#24134D" />
						<circle cx="12.3" cy="11.6" r="1.5" fill="#24134D" />
					</g>
				</>
			) }
			{ kind === 2 && (
				<>
					<rect
						x="8"
						y="6"
						width="134"
						height="72"
						rx="10"
						{ ...box }
					/>
					<rect
						x="20"
						y="20"
						width="80"
						height="8"
						rx="4"
						fill="#E6DEFF"
					/>
					<rect
						x="20"
						y="34"
						width="56"
						height="8"
						rx="4"
						fill="#E6DEFF"
					/>
					<rect
						x="20"
						y="50"
						width="52"
						height="18"
						rx="6"
						fill="#24134D"
					/>
					<rect
						x="78"
						y="50"
						width="52"
						height="18"
						rx="6"
						{ ...box }
					/>
				</>
			) }
			{ kind === 3 && (
				<>
					<rect
						x="8"
						y="6"
						width="134"
						height="72"
						rx="10"
						{ ...box }
					/>
					<circle cx="28" cy="28" r="7" fill="#C4320A" />
					<rect
						x="42"
						y="23"
						width="80"
						height="10"
						rx="5"
						fill="#E6DEFF"
					/>
					<circle cx="28" cy="56" r="7" fill="#B87503" />
					<rect
						x="42"
						y="51"
						width="60"
						height="10"
						rx="5"
						fill="#E6DEFF"
					/>
				</>
			) }
		</svg>
	);
};
