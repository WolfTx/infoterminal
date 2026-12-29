import type { Component } from 'svelte';
import Accessibility from '@lucide/svelte/icons/accessibility';
import Activity from '@lucide/svelte/icons/activity';
import Armchair from '@lucide/svelte/icons/armchair';
import ArrowLeft from '@lucide/svelte/icons/arrow-left';
import ArrowRight from '@lucide/svelte/icons/arrow-right';
import Baby from '@lucide/svelte/icons/baby';
import BadgeCheck from '@lucide/svelte/icons/badge-check';
import Ban from '@lucide/svelte/icons/ban';
import Banknote from '@lucide/svelte/icons/banknote';
import Bath from '@lucide/svelte/icons/bath';
import BedDouble from '@lucide/svelte/icons/bed-double';
import BedSingle from '@lucide/svelte/icons/bed-single';
import Bell from '@lucide/svelte/icons/bell';
import Bike from '@lucide/svelte/icons/bike';
import Binoculars from '@lucide/svelte/icons/binoculars';
import BookOpen from '@lucide/svelte/icons/book-open';
import Building2 from '@lucide/svelte/icons/building-2';
import Bus from '@lucide/svelte/icons/bus';
import BusFront from '@lucide/svelte/icons/bus-front';
import CableCar from '@lucide/svelte/icons/cable-car';
import CalendarCheck from '@lucide/svelte/icons/calendar-check';
import CalendarDays from '@lucide/svelte/icons/calendar-days';
import CalendarPlus from '@lucide/svelte/icons/calendar-plus';
import Camera from '@lucide/svelte/icons/camera';
import Car from '@lucide/svelte/icons/car';
import Castle from '@lucide/svelte/icons/castle';
import Check from '@lucide/svelte/icons/check';
import ChevronDown from '@lucide/svelte/icons/chevron-down';
import ChevronLeft from '@lucide/svelte/icons/chevron-left';
import ChevronRight from '@lucide/svelte/icons/chevron-right';
import ChevronUp from '@lucide/svelte/icons/chevron-up';
import Church from '@lucide/svelte/icons/church';
import CircleAlert from '@lucide/svelte/icons/circle-alert';
import Clock from '@lucide/svelte/icons/clock';
import CloudSun from '@lucide/svelte/icons/cloud-sun';
import Coffee from '@lucide/svelte/icons/coffee';
import ConciergeBell from '@lucide/svelte/icons/concierge-bell';
import Construction from '@lucide/svelte/icons/construction';
import CookingPot from '@lucide/svelte/icons/cooking-pot';
import CreditCard from '@lucide/svelte/icons/credit-card';
import Dog from '@lucide/svelte/icons/dog';
import DoorOpen from '@lucide/svelte/icons/door-open';
import Download from '@lucide/svelte/icons/download';
import Droplets from '@lucide/svelte/icons/droplets';
import Dumbbell from '@lucide/svelte/icons/dumbbell';
import Euro from '@lucide/svelte/icons/euro';
import ExternalLink from '@lucide/svelte/icons/external-link';
import Eye from '@lucide/svelte/icons/eye';
import Flag from '@lucide/svelte/icons/flag';
import Flower2 from '@lucide/svelte/icons/flower-2';
import Footprints from '@lucide/svelte/icons/footprints';
import Gauge from '@lucide/svelte/icons/gauge';
import Globe from '@lucide/svelte/icons/globe';
import Hand from '@lucide/svelte/icons/hand';
import HandHeart from '@lucide/svelte/icons/hand-heart';
import Heart from '@lucide/svelte/icons/heart';
import HeartHandshake from '@lucide/svelte/icons/heart-handshake';
import House from '@lucide/svelte/icons/house';
import Image from '@lucide/svelte/icons/image';
import Info from '@lucide/svelte/icons/info';
import KeyRound from '@lucide/svelte/icons/key-round';
import Landmark from '@lucide/svelte/icons/landmark';
import Leaf from '@lucide/svelte/icons/leaf';
import Lock from '@lucide/svelte/icons/lock';
import LogIn from '@lucide/svelte/icons/log-in';
import LogOut from '@lucide/svelte/icons/log-out';
import Luggage from '@lucide/svelte/icons/luggage';
import Mail from '@lucide/svelte/icons/mail';
import Map from '@lucide/svelte/icons/map';
import MapPin from '@lucide/svelte/icons/map-pin';
import Maximize from '@lucide/svelte/icons/maximize';
import MessageCircle from '@lucide/svelte/icons/message-circle';
import Milestone from '@lucide/svelte/icons/milestone';
import Minimize from '@lucide/svelte/icons/minimize';
import Minus from '@lucide/svelte/icons/minus';
import Mountain from '@lucide/svelte/icons/mountain';
import MountainSnow from '@lucide/svelte/icons/mountain-snow';
import PawPrint from '@lucide/svelte/icons/paw-print';
import Percent from '@lucide/svelte/icons/percent';
import Phone from '@lucide/svelte/icons/phone';
import Plus from '@lucide/svelte/icons/plus';
import QrCode from '@lucide/svelte/icons/qr-code';
import Refrigerator from '@lucide/svelte/icons/refrigerator';
import Route from '@lucide/svelte/icons/route';
import Ruler from '@lucide/svelte/icons/ruler';
import Scissors from '@lucide/svelte/icons/scissors';
import ShieldCheck from '@lucide/svelte/icons/shield-check';
import ShowerHead from '@lucide/svelte/icons/shower-head';
import Signpost from '@lucide/svelte/icons/signpost';
import Siren from '@lucide/svelte/icons/siren';
import Smartphone from '@lucide/svelte/icons/smartphone';
import Snowflake from '@lucide/svelte/icons/snowflake';
import Sofa from '@lucide/svelte/icons/sofa';
import Sparkles from '@lucide/svelte/icons/sparkles';
import SquareParking from '@lucide/svelte/icons/square-parking';
import Stethoscope from '@lucide/svelte/icons/stethoscope';
import Store from '@lucide/svelte/icons/store';
import Sun from '@lucide/svelte/icons/sun';
import Sunrise from '@lucide/svelte/icons/sunrise';
import Sunset from '@lucide/svelte/icons/sunset';
import Tent from '@lucide/svelte/icons/tent';
import Thermometer from '@lucide/svelte/icons/thermometer';
import Ticket from '@lucide/svelte/icons/ticket';
import Timer from '@lucide/svelte/icons/timer';
import TrafficCone from '@lucide/svelte/icons/traffic-cone';
import TrainFront from '@lucide/svelte/icons/train-front';
import TreePine from '@lucide/svelte/icons/tree-pine';
import Trees from '@lucide/svelte/icons/trees';
import TrendingDown from '@lucide/svelte/icons/trending-down';
import TrendingUp from '@lucide/svelte/icons/trending-up';
import TriangleAlert from '@lucide/svelte/icons/triangle-alert';
import Trophy from '@lucide/svelte/icons/trophy';
import Tv from '@lucide/svelte/icons/tv';
import User from '@lucide/svelte/icons/user';
import Users from '@lucide/svelte/icons/users';
import Utensils from '@lucide/svelte/icons/utensils';
import Volume1 from '@lucide/svelte/icons/volume-1';
import Volume2 from '@lucide/svelte/icons/volume-2';
import VolumeX from '@lucide/svelte/icons/volume-x';
import Wifi from '@lucide/svelte/icons/wifi';
import Wind from '@lucide/svelte/icons/wind';
import Wine from '@lucide/svelte/icons/wine';
import Wrench from '@lucide/svelte/icons/wrench';
import X from '@lucide/svelte/icons/x';

/**
 * Symbole, die Inhalte (Feld „symbol“ in den YAML-Dateien) und Oberfläche verwenden dürfen.
 * Quelle: Lucide, ISC-Lizenz. Eine neue Kennung wird hier importiert und eingetragen.
 */
export const SYMBOLS = {
  accessibility: Accessibility,
  activity: Activity,
  armchair: Armchair,
  'arrow-left': ArrowLeft,
  'arrow-right': ArrowRight,
  baby: Baby,
  'badge-check': BadgeCheck,
  ban: Ban,
  banknote: Banknote,
  bath: Bath,
  'bed-double': BedDouble,
  'bed-single': BedSingle,
  bell: Bell,
  bike: Bike,
  binoculars: Binoculars,
  'book-open': BookOpen,
  'building-2': Building2,
  bus: Bus,
  'bus-front': BusFront,
  'cable-car': CableCar,
  'calendar-check': CalendarCheck,
  'calendar-days': CalendarDays,
  'calendar-plus': CalendarPlus,
  camera: Camera,
  car: Car,
  castle: Castle,
  check: Check,
  'chevron-down': ChevronDown,
  'chevron-left': ChevronLeft,
  'chevron-right': ChevronRight,
  'chevron-up': ChevronUp,
  church: Church,
  'circle-alert': CircleAlert,
  clock: Clock,
  'cloud-sun': CloudSun,
  coffee: Coffee,
  'concierge-bell': ConciergeBell,
  construction: Construction,
  'cooking-pot': CookingPot,
  'credit-card': CreditCard,
  dog: Dog,
  'door-open': DoorOpen,
  download: Download,
  droplets: Droplets,
  dumbbell: Dumbbell,
  euro: Euro,
  'external-link': ExternalLink,
  eye: Eye,
  flag: Flag,
  'flower-2': Flower2,
  footprints: Footprints,
  gauge: Gauge,
  globe: Globe,
  hand: Hand,
  'hand-heart': HandHeart,
  heart: Heart,
  'heart-handshake': HeartHandshake,
  house: House,
  image: Image,
  info: Info,
  'key-round': KeyRound,
  landmark: Landmark,
  leaf: Leaf,
  lock: Lock,
  'log-in': LogIn,
  'log-out': LogOut,
  luggage: Luggage,
  mail: Mail,
  map: Map,
  'map-pin': MapPin,
  maximize: Maximize,
  'message-circle': MessageCircle,
  milestone: Milestone,
  minimize: Minimize,
  minus: Minus,
  mountain: Mountain,
  'mountain-snow': MountainSnow,
  'paw-print': PawPrint,
  percent: Percent,
  phone: Phone,
  plus: Plus,
  'qr-code': QrCode,
  refrigerator: Refrigerator,
  route: Route,
  ruler: Ruler,
  scissors: Scissors,
  'shield-check': ShieldCheck,
  'shower-head': ShowerHead,
  signpost: Signpost,
  siren: Siren,
  smartphone: Smartphone,
  snowflake: Snowflake,
  sofa: Sofa,
  sparkles: Sparkles,
  'square-parking': SquareParking,
  stethoscope: Stethoscope,
  store: Store,
  sun: Sun,
  sunrise: Sunrise,
  sunset: Sunset,
  tent: Tent,
  thermometer: Thermometer,
  ticket: Ticket,
  timer: Timer,
  'traffic-cone': TrafficCone,
  'train-front': TrainFront,
  'tree-pine': TreePine,
  trees: Trees,
  'trending-down': TrendingDown,
  'trending-up': TrendingUp,
  'triangle-alert': TriangleAlert,
  trophy: Trophy,
  tv: Tv,
  user: User,
  users: Users,
  utensils: Utensils,
  'volume-1': Volume1,
  'volume-2': Volume2,
  'volume-x': VolumeX,
  wifi: Wifi,
  wind: Wind,
  wine: Wine,
  wrench: Wrench,
  x: X,
} satisfies Record<string, Component<any>>;

export type SymbolName = keyof typeof SYMBOLS;

export function symbol(name: string): Component<any> {
  const known = SYMBOLS[name as SymbolName] as Component<any> | undefined;
  if (!known) console.warn(`Unbekanntes Symbol „${name}“`);
  return known ?? Info;
}
