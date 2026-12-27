<?php
/**
 * Sorts the fields of the `detail` block by what a visitor wants to know.
 *
 * @package evangtermine
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The fields of an event depend on its input mask, and organizers can name their own. The calendar sends them as label => HTML in one
 * list. The same technical field means different things per input mask, so the label decides (D59).
 *
 * A label that is not known here is never dropped: it belongs to the group OTHER.
 */
class Evangtermine_Eventfields {

	const PROGRAMME = 'programme';
	const FACTS     = 'facts';
	const PLACE     = 'place';
	const CONTACT   = 'contact';
	const ABOUT     = 'about';
	const HIDDEN    = 'hidden';
	const OTHER     = 'other';

	/**
	 * Group => labels as the calendar writes them (compared without case and a colon at the end).
	 */
	const LABELS = array(
		// Who and what.
		self::PROGRAMME => array(
			'Mitwirkende',
			'Mitwirkende am Gottesdienst',
			'Referent:innen',
			'Referent/in',
			'Referenten',
			'BeschreibungReferent/in',
			'Leitung',
			'Leitung/Moderation',
			'Prediger',
			'Prediger/in',
			'Predigt',
			'Pfarrer/in, Liturg/in',
			'Kirchenmusik',
			'Interpreten',
			'aufgeführte Werke',
			'weitere Angaben (Musik o. Ä.)',
			'in Kooperation mit',
		),
		// What a visitor needs to decide and to prepare.
		self::FACTS     => array(
			'Eintritt',
			'Kosten',
			'Preis/Kosten',
			'Reisepreis',
			'familienfreundlich',
			'Altersgruppe',
			'Gruppengröße',
			'Ausweichtermin und/oder Ort',
			'Zusätzliche Zeitangaben',
			'Online/Offline',
			'Ferien',
			'Reiseleistungen',
			'Unterbringung',
			'Verpflegung',
			'Anreise und weitere Transportmittel',
			'Bergbahn',
			'Abendmahl',
			'Angaben zur Barrierefreiheit',
			'Sprache(n)',
		),
		self::PLACE     => array(
			'Treffpunkt / Wegbeschreibung',
			'politische Gemeinde des Gottesdienstortes', // Usually the town of the place; then it is a repetition.
		),
		self::CONTACT   => array(
			'Verantwortlich',
			'Pfarramt',
			'Telefon des Pfarramtes',
			'Emailadresse des Pfarramts',
			'Email des Pfarramts',
			'E-Mail',
			'email',
		),
		// Classification, small at the end.
		self::ABOUT     => array(
			'Zielgruppe',
			'Bereich',
			'Region',
			'Art der Veranstaltung',
			'Art der Erwachsenenbildungsveranstaltung',
			'Veranstaltungsart',
			'Veranstaltungsnummer',
			'musikalische Kategorie',
			'Orgelreiseweg Franken-Schwaben',
			'Fortbildungsform',
			'Berufsgruppe',
			'Dekanatsbezirk',
			'Landkreis',
			'Regierungsbezirk',
		),
		// Data for the work with the calendar.
		self::HIDDEN    => array(
			'Art der Veröffentlichung',
			'Handlungsfeld',
			'Handlungsfeld 2 (optional)',
			'Öffentlich oder Intern',
			'Veranstaltung "Mach Kirchenmusik"',
			'HD-Bild für Citykirche',
		),
	);

	/**
	 * Labels whose "Nein" says nothing. With any other label "Nein" is an answer ("Abendmahl", "Anmeldung nötig") and stays.
	 */
	const YES_ONLY = array( 'familienfreundlich', 'Bergbahn', 'Orgelreiseweg Franken-Schwaben' );

	/**
	 * Labels with an icon of their own => name in the class `et_fact_<name>`.
	 */
	const ICONS = array(
		'Eintritt'                    => 'price',
		'Kosten'                      => 'price',
		'Preis/Kosten'                => 'price',
		'Reisepreis'                  => 'price',
		'familienfreundlich'          => 'people',
		'Altersgruppe'                => 'people',
		'Gruppengröße'                => 'people',
		'Ausweichtermin und/oder Ort' => 'weather',
		'Zusätzliche Zeitangaben'     => 'time',
	);

	/**
	 * Group of a label.
	 *
	 * @param string $label Label.
	 * @return string One of the constants.
	 */
	public static function group( $label ) {
		foreach ( self::LABELS as $group => $labels ) {
			if ( self::is_one_of( $label, $labels ) ) {
				return $group;
			}
		}
		return self::OTHER;
	}

	/**
	 * Fields of a group in the order of its labels: the person before the office, the office before its telephone number.
	 *
	 * @param array[] $fields Fields with `label`.
	 * @param string  $group  Group.
	 * @return array[]
	 */
	public static function sort( array $fields, $group ) {
		$sorted = array();
		foreach ( isset( self::LABELS[ $group ] ) ? self::LABELS[ $group ] : array() as $label ) {
			foreach ( $fields as $index => $field ) {
				if ( self::is_one_of( $field['label'], array( $label ) ) ) {
					$sorted[] = $field;
					unset( $fields[ $index ] );
				}
			}
		}
		return array_merge( $sorted, array_values( $fields ) );
	}

	/**
	 * Name of the icon of a label.
	 *
	 * @param string $label Label.
	 * @return string `info` if it has none of its own.
	 */
	public static function icon( $label ) {
		foreach ( self::ICONS as $name => $icon ) {
			if ( self::is_one_of( $label, array( $name ) ) ) {
				return $icon;
			}
		}
		return 'info';
	}

	/**
	 * Whether a value tells the visitor nothing: "keine Angabe", everybody as target group, or "Nein" where only "Ja" is worth a line.
	 *
	 * @param string $label Label.
	 * @param string $value Plain text.
	 * @return bool
	 */
	public static function is_empty( $label, $value ) {
		$value = strtolower( trim( $value ) );
		return in_array( $value, array( '', 'keine angabe' ), true )
			|| ( self::is_everybody( $value ) && self::is_one_of( $label, array( 'Zielgruppe' ) ) )
			|| ( 'nein' === $value && self::is_one_of( $label, self::YES_ONLY ) );
	}

	/**
	 * Whether a target group is everybody: "Alle" and "Alle Zielgruppen" are the same choice in the calendar.
	 *
	 * @param string $value Target group.
	 * @return bool
	 */
	public static function is_everybody( $value ) {
		return in_array( strtolower( trim( (string) $value ) ), array( 'alle', 'alle zielgruppen' ), true );
	}

	/**
	 * Label with a capital letter at the start, also with an umlaut ("übernachtung").
	 *
	 * @param string $label Label.
	 * @return string
	 */
	public static function title( $label ) {
		$capitals = array(
			'ä' => 'Ä',
			'ö' => 'Ö',
			'ü' => 'Ü',
		);
		$first    = substr( $label, 0, 2 ); // An umlaut has two bytes.
		return isset( $capitals[ $first ] ) ? $capitals[ $first ] . substr( $label, 2 ) : ucfirst( $label );
	}

	/**
	 * Compares labels without case and a colon at the end.
	 *
	 * @param string   $label  Label.
	 * @param string[] $labels Labels.
	 * @return bool
	 */
	public static function is_one_of( $label, array $labels ) {
		$plain = static function ( $text ) {
			return strtolower( rtrim( trim( (string) $text ), ': ' ) );
		};
		return in_array( $plain( $label ), array_map( $plain, $labels ), true );
	}
}
