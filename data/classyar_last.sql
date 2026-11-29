-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: May 01, 2026 at 02:15 PM
-- Server version: 11.8.3-MariaDB
-- PHP Version: 8.2.12

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `classyar`
--

-- --------------------------------------------------------

--
-- Table structure for table `categories`
--

CREATE TABLE `categories` (
  `id` int(11) NOT NULL,
  `name` varchar(100) NOT NULL,
  `deleted` tinyint(1) DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `categories`
--

INSERT INTO `categories` (`id`, `name`, `deleted`) VALUES
(1, 'کامپیوتری', 0),
(2, 'فنی', 0),
(3, 'هنری', 0),
(4, 'علمی', 0),
(5, 'انسانی', 0),
(6, 'ریاضی', 0),
(7, 'ورزشی', 0),
(8, 'انگلیسی', 0),
(9, 'مذهبی', 0),
(10, 'test', 0);

-- --------------------------------------------------------

--
-- Table structure for table `classes`
--

CREATE TABLE `classes` (
  `id` int(11) NOT NULL,
  `mdl_id` int(11) DEFAULT NULL,
  `term_id` int(11) DEFAULT NULL,
  `time` varchar(100) DEFAULT NULL,
  `course_id` int(11) DEFAULT NULL,
  `teacher_id` int(11) DEFAULT NULL,
  `price` int(10) DEFAULT NULL,
  `room_id` int(11) DEFAULT NULL,
  `seat7` int(11) DEFAULT NULL,
  `seat8` int(11) DEFAULT NULL,
  `seat9` int(11) DEFAULT NULL,
  `deleted` int(1) NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `courses`
--

CREATE TABLE `courses` (
  `id` int(11) NOT NULL,
  `crsid` int(20) NOT NULL,
  `name` varchar(50) NOT NULL,
  `category_id` int(11) DEFAULT NULL,
  `deleted` tinyint(1) DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `courses`
--

INSERT INTO `courses` (`id`, `crsid`, `name`, `category_id`, `deleted`) VALUES
(1, 1650, 'معرفت شناسی', 5, 0),
(2, 1680, 'تفکر علمی', 5, 0),
(3, 1812, 'ذهن خلاق', 5, 0),
(4, 1813, 'تفکر طراح، سازنده و خلاق', 5, 0),
(5, 1831, 'من یادگیرنده', 5, 0),
(6, 1840, 'مهارت های نرم', 5, 0),
(7, 1841, 'جنگ اندیشه', 5, 0),
(8, 1890, 'مرکز رشد نوآوری', 5, 0),
(9, 3160, 'جامعه شناسی', 5, 0),
(10, 3300, 'داستان اقتصاد', 5, 0),
(11, 3310, 'بلاکچین', 5, 0),
(12, 3320, 'شکست ملت‌ها', 5, 0),
(13, 4210, 'اهل قلم', 5, 0),
(14, 4220, 'داستان نویسی', 5, 0),
(15, 7805, 'فن بیان و روش ارائه', 5, 0),
(16, 9310, 'کارآگاه تاریخ', 5, 0),
(17, 4110, 'Eng STARTER', 8, 0),
(18, 4111, 'Eng BA1', 8, 0),
(19, 4112, 'Eng BA2', 8, 0),
(20, 4113, 'Eng EL1', 8, 0),
(21, 4114, 'Eng EL2', 8, 0),
(22, 4115, 'Eng EL3', 8, 0),
(23, 4116, 'Eng EL4', 8, 0),
(24, 4117, 'Eng PI1', 8, 0),
(25, 4118, 'Eng PI2', 8, 0),
(26, 4119, 'Eng PI3', 8, 0),
(27, 4120, 'Eng PI4', 8, 0),
(28, 5106, 'ریاضی پیشرفته', 6, 0),
(29, 5108, 'خلاقیت ریاضی', 6, 0),
(30, 5143, 'بیایید فکر کنیم ۱', 6, 0),
(31, 5144, 'بیایید فکر کنیم ۲', 6, 0),
(32, 5145, 'بیایید فکر کنیم ۳', 6, 0),
(33, 5146, 'بیایید فکر کنیم ۴', 6, 0),
(34, 5147, 'بیایید فکر کنیم ۵', 6, 0),
(35, 5148, 'بیایید فکر کنیم ۶', 6, 0),
(36, 5050, 'چالش ها و مسابقات علمی', 4, 0),
(37, 5200, 'مبانی نجوم', 4, 0),
(38, 5205, 'آسمان و تابستان ۱', 4, 0),
(39, 5206, 'آسمان و تابستان ۲', 4, 0),
(40, 5212, 'نجوم مدرن و گرانش', 4, 0),
(41, 5233, 'کارگاه سیارات', 4, 0),
(42, 5236, 'چالش های انسان در فضا', 4, 0),
(43, 5245, 'خورشید و ستارگان', 4, 0),
(44, 5301, 'فیزیک پیشرفته', 4, 0),
(45, 5303, 'سرگرمی های فیزیک', 4, 0),
(46, 5304, 'سلام بر فیزیک', 4, 0),
(47, 5391, 'انرژی های نوین', 4, 0),
(48, 5402, 'سرگرمی های شیمی', 4, 0),
(49, 5403, 'سلام بر شیمی', 4, 0),
(50, 5420, 'شیمی عملی', 4, 0),
(51, 5512, 'زمین در حرکت', 4, 0),
(52, 5520, 'سفر به دنیای سنگ ها', 4, 0),
(53, 5704, 'آزمایشگاه زیست شناسی', 4, 0),
(54, 5705, 'نیک زی', 4, 0),
(55, 5740, 'سفر به آینده طبیعت', 4, 0),
(56, 5790, 'میکروب شناسی مقدماتی', 4, 0),
(57, 5792, 'میکروب شناسی پیشرفته', 4, 0),
(58, 5791, 'دنیای میکروسکوپ', 4, 0),
(59, 5914, 'اندام شناسی و تشریح', 4, 0),
(60, 5915, 'رفتار جانوران', 4, 0),
(61, 6114, 'پیکارگران بدن', 4, 0),
(62, 6120, 'خوردنی ها', 4, 0),
(63, 6149, 'کمک های اولیه', 4, 0),
(64, 6150, 'دنیای درمان', 4, 0),
(65, 6300, 'کشاورزی و دامپروری', 4, 0),
(66, 8111, 'خلاقیت و بازی سازی', 4, 0),
(67, 6550, 'نیکچاپ', 2, 0),
(68, 6652, 'ریخته گری', 2, 0),
(69, 6704, 'لذت تکنولوژی', 2, 0),
(70, 6705, 'تعمیرات خانگی', 2, 0),
(71, 6705, 'فن و زندگی', 2, 0),
(72, 6708, 'نقشه کشی کامپیوتری', 2, 0),
(73, 6712, 'فلزکاری مدرن', 2, 0),
(74, 6715, 'کارگاه تراشکاری', 2, 0),
(75, 6740, 'کار با چوب', 2, 0),
(76, 6810, 'الکترومکانیک مقدماتی', 2, 0),
(77, 6811, 'الکترومکانیک پیشرفته', 2, 0),
(78, 6812, 'کای روبات', 2, 0),
(79, 6826, 'هواپیما مدل', 2, 0),
(80, 6827, 'هواپیما مدل پیشرفته', 2, 0),
(81, 6828, 'راکت مدل', 2, 0),
(82, 6829, 'راکت مدل پیشرفته', 2, 0),
(83, 6886, 'بسته بندی صنعتی', 2, 0),
(84, 6931, 'سازه های بتنی', 2, 0),
(85, 6932, 'سازه های خشتی', 2, 0),
(86, 6935, 'پل ماکارونی', 2, 0),
(87, 6971, 'الکترونیک ۱', 2, 0),
(88, 6972, 'الکترونیک ۲', 2, 0),
(89, 7311, 'ساخت ماکت', 2, 0),
(90, 7312, 'ساخت ماکت پیشرفته', 2, 0),
(91, 7361, 'منبت کاری', 2, 0),
(92, 7362, 'نقشبندی روی چوب', 2, 0),
(93, 7365, 'معرق', 2, 0),
(94, 7366, 'تابلو نقش برجسته مقدماتی', 2, 0),
(95, 7367, 'تابلو نقش برجسته پیشرفته', 2, 0),
(96, 7368, 'حکاکی روی فلز', 2, 0),
(97, 7474, 'ساخت آبنما', 2, 0),
(98, 7475, 'دکورسازی مقدماتی', 2, 0),
(99, 7476, 'دکورسازی پیشرفته', 2, 0),
(100, 8355, 'زندگی اردویی', 2, 0),
(101, 6211, 'سخت افزار', 1, 0),
(102, 6221, 'پایتون ۱', 1, 0),
(103, 6222, 'پایتون ۲', 1, 0),
(104, 6225, 'پردازش تصویر', 1, 0),
(105, 6228, 'جنگو', 1, 0),
(106, 6231, 'آردوینو', 1, 0),
(107, 6230, 'اینترنت اشیا', 1, 0),
(108, 6241, 'وب ۱', 1, 0),
(109, 6242, 'وب ۲', 1, 0),
(110, 6244, 'javascript', 1, 0),
(111, 6246, 'php 1', 1, 0),
(112, 7667, 'اسکچاپ', 1, 0),
(113, 7750, 'بلندر', 1, 0),
(114, 2112, 'ترتیل', 9, 0),
(115, 2117, 'زلال چشمه های نور', 9, 0),
(116, 2220, 'درس هایی از نهج البلاغه', 9, 0),
(117, 2500, 'اخلاق اسلامی', 9, 0),
(118, 2621, 'اطلس آسمانی علوی', 9, 0),
(119, 2622, 'اطلس آسمانی نبوی', 9, 0),
(120, 2625, 'راز سرنوشت', 9, 0),
(121, 2626, 'شاگرد اول', 9, 0),
(122, 2629, 'یک مرد و هفت میدان', 9, 0),
(123, 2631, 'He will come ۱', 9, 0),
(124, 2632, 'He will come ۲', 9, 0),
(125, 2640, 'ناگهان طلوع', 9, 0),
(126, 7801, 'سرود', 9, 0),
(127, 6410, 'پخت و پز', 3, 0),
(128, 7363, 'نقشبندی مشبک', 3, 0),
(129, 7380, 'سفال کتیبه ای', 3, 0),
(130, 7401, 'طراحی با مداد مقدماتی', 3, 0),
(131, 7402, 'طراحی با مداد پیشرفته', 3, 0),
(132, 7415, 'کاریکاتور', 3, 0),
(133, 7420, 'پرسپکتیو ۱', 3, 0),
(134, 7421, 'پرسپکتیو ۲', 3, 0),
(135, 7477, 'طراحی با کاشی', 3, 0),
(136, 7501, 'مداد رنگی', 3, 0),
(137, 7503, 'نقاشی با گواش', 3, 0),
(138, 7505, 'رنگ روغن', 3, 0),
(139, 7510, 'ویترای', 3, 0),
(140, 7603, 'طراحی لوگو', 3, 0),
(141, 7605, 'طراحی پوستر', 3, 0),
(142, 7611, 'خوشنویسی تحریری', 3, 0),
(143, 7612, 'خوشنویسی نستعلیق قلم درشت', 3, 0),
(144, 7614, 'خوشنویسی ثلث', 3, 0),
(145, 7615, 'خوشنویسی شکسته', 3, 0),
(146, 7619, 'نقاشیخط', 3, 0),
(147, 7620, 'تذهیب', 3, 0),
(148, 7660, 'رازهای گرافیک ۱', 3, 0),
(149, 7661, 'رازهای گرافیک ۲', 3, 0),
(150, 7700, 'درون قاب', 3, 0),
(151, 7920, 'نمایش', 3, 0),
(152, 7925, 'نمایش رادیویی', 2, 0),
(153, 8150, 'بازی های میدانی', 7, 0),
(154, 8210, 'فوتبال', 7, 0),
(155, 8212, 'فوتسال', 7, 0),
(156, 8215, 'بسکتبال', 7, 0),
(157, 8216, 'بسکتبال پیشرفته', 7, 0),
(158, 8220, 'والیبال', 7, 0),
(159, 8221, 'والیبال پیشرفته', 7, 0),
(160, 8225, 'هندبال', 7, 0),
(161, 8230, 'پینگ پنگ', 7, 0),
(162, 8235, 'بدمینتون', 7, 0),
(163, 8299, 'شنا', 7, 0),
(164, 5300, 'دومینوی علمی', 4, 0),
(165, 3401, 'حقوقدان نوجوان', 5, 0),
(166, 3500, 'مدیریت', 5, 0),
(167, 9300, 'آزمایشگاه تاریخ', 5, 0),
(168, 6226, 'هوش مصنوعی', 1, 0),
(169, 6708, 'مبانی نقشه کشی', 2, 0),
(170, 5401, 'شیمی پیشرفته', 4, 0),
(171, 7661, 'طراحی هویت بصری', 3, 0),
(172, 2036, 'ساخت اسکیپ باکس', 6, 0),
(173, 6392, 'ماهی و آکواریوم', 4, 0),
(174, 6247, 'php 2', 1, 0),
(175, 3300, 'سواد مالی', 5, 0),
(176, 2611, 'هک تاریخ', 9, 0),
(177, 6100, 'درمانگران', 4, 0);

-- --------------------------------------------------------

--
-- Table structure for table `enrolls`
--

CREATE TABLE `enrolls` (
  `id` int(11) NOT NULL,
  `student_id` int(11) DEFAULT NULL,
  `class_id` int(11) DEFAULT NULL,
  `timestamp` int(20) DEFAULT NULL,
  `feedback_score` int(10) DEFAULT NULL,
  `feedback_description` text DEFAULT NULL,
  `feedback_time` int(20) DEFAULT NULL,
  `deleted` tinyint(1) DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `prerequisites`
--

CREATE TABLE `prerequisites` (
  `id` int(11) NOT NULL,
  `class_id` int(11) DEFAULT NULL,
  `course_id` int(11) DEFAULT NULL,
  `alternative_text` text DEFAULT NULL,
  `deleted` tinyint(1) DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `rooms`
--

CREATE TABLE `rooms` (
  `id` int(11) NOT NULL,
  `name` varchar(100) NOT NULL,
  `deleted` tinyint(1) DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `rooms`
--

INSERT INTO `rooms` (`id`, `name`, `deleted`) VALUES
(1, 'آزمایشگاه زیست', 0),
(2, 'آزمایشگاه فیزیک', 0),
(3, 'استخر دبستان', 0),
(4, 'هفتم الف', 0),
(5, 'هفتم ب', 0),
(6, 'هفتم ج', 0),
(7, 'هشتم الف', 0),
(8, 'هشتم ب', 0),
(9, 'هشتم ج', 0),
(10, 'زمین بسکتبال', 0),
(11, 'زمین والیبال', 0),
(12, 'سالن سرپوشیده', 0),
(13, 'سالن مشترک', 0),
(14, 'سایت ۱', 0),
(15, 'سایت ۲', 0),
(16, 'نهم الف', 0),
(17, 'نهم ب', 0),
(18, 'نهم ج', 0),
(19, 'عمومی ۱', 0),
(20, 'عمومی ۲', 0),
(21, 'غذاخوری', 0),
(22, 'کارگروهی', 0),
(23, 'کارگاه ۱', 0),
(24, 'کارگاه ۲', 0),
(25, 'کارگاه ۳', 0),
(26, 'کتابخانه', 0),
(27, 'موزه علوم', 0),
(28, 'نمازخانه', 0),
(29, 'test', 0);

-- --------------------------------------------------------

--
-- Table structure for table `settings`
--

CREATE TABLE `settings` (
  `id` int(11) NOT NULL,
  `name` varchar(100) NOT NULL,
  `value` text DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `settings`
--

INSERT INTO `settings` (`id`, `name`, `value`) VALUES
(1, 'Quantiles Count', '4'),
(2, 'Quantiles Duration', '900'),
(3, 'Times Information', '{\n  \"times\": [\n    { \"id\": 1, \"label\": \"زنگ اول دوشنبه\" },\n    { \"id\": 2, \"label\": \"زنگ دوم دوشنبه\" },\n    { \"id\": 3, \"label\": \"زنگ سوم دوشنبه\" },\n    { \"id\": 4, \"label\": \"زنگ چهارم دوشنبه\" },\n    { \"id\": 5, \"label\": \"زنگ اول پنجشنبه\" },\n    { \"id\": 6, \"label\": \"زنگ دوم پنجشنبه\" },\n    { \"id\": 7, \"label\": \"زنگ سوم پنجشنبه\" },\n    { \"id\": 8, \"label\": \"زنگ چهارم پنجشنبه\" }\n  ]\n}\n'),
(4, 'Academic Years Count', '3'),
(5, 'Necessary Categories', '7,8');

-- --------------------------------------------------------

--
-- Table structure for table `students`
--

CREATE TABLE `students` (
  `id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `cohort` int(5) DEFAULT NULL,
  `english` varchar(50) DEFAULT NULL,
  `quantile` int(5) DEFAULT NULL,
  `msg` text DEFAULT NULL,
  `deleted` int(1) NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `teachers`
--

CREATE TABLE `teachers` (
  `id` int(11) NOT NULL,
  `user_id` int(5) NOT NULL,
  `times` text DEFAULT NULL,
  `deleted` int(1) NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `teacher_class`
--

CREATE TABLE `teacher_class` (
  `id` int(11) NOT NULL,
  `teacher_id` int(11) DEFAULT NULL,
  `course_id` int(11) DEFAULT NULL,
  `deleted` tinyint(1) DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `terms`
--

CREATE TABLE `terms` (
  `id` int(11) NOT NULL,
  `mdl_id` int(5) DEFAULT NULL,
  `name` varchar(100) NOT NULL,
  `start` varchar(20) NOT NULL,
  `end` varchar(20) NOT NULL,
  `first_open_time` varchar(20) DEFAULT NULL,
  `close_time` varchar(20) DEFAULT NULL,
  `editable` tinyint(1) DEFAULT 1,
  `deleted` tinyint(1) DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `users`
--

CREATE TABLE `users` (
  `id` int(11) NOT NULL,
  `mdl_id` int(11) NOT NULL,
  `role` varchar(50) NOT NULL,
  `suspend` int(1) NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `users`
--

INSERT INTO `users` (`id`, `mdl_id`, `role`, `suspend`) VALUES
(1, 2, 'admin', 0), -- bnd : (1, 301, 'admin', 0)

--
-- Indexes for dumped tables
--

--
-- Indexes for table `categories`
--
ALTER TABLE `categories`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `classes`
--
ALTER TABLE `classes`
  ADD PRIMARY KEY (`id`),
  ADD KEY `term_id` (`term_id`),
  ADD KEY `course_id` (`course_id`),
  ADD KEY `teacher_id` (`teacher_id`),
  ADD KEY `room_id` (`room_id`);

--
-- Indexes for table `courses`
--
ALTER TABLE `courses`
  ADD PRIMARY KEY (`id`),
  ADD KEY `category_id` (`category_id`);

--
-- Indexes for table `enrolls`
--
ALTER TABLE `enrolls`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uniq_enroll_student_class` (`student_id`,`class_id`),
  ADD KEY `student_id` (`student_id`),
  ADD KEY `class_id` (`class_id`);

--
-- Indexes for table `prerequisites`
--
ALTER TABLE `prerequisites`
  ADD PRIMARY KEY (`id`),
  ADD KEY `class_id` (`class_id`),
  ADD KEY `course_id` (`course_id`);

--
-- Indexes for table `rooms`
--
ALTER TABLE `rooms`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `settings`
--
ALTER TABLE `settings`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `students`
--
ALTER TABLE `students`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `teachers`
--
ALTER TABLE `teachers`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `teacher_class`
--
ALTER TABLE `teacher_class`
  ADD PRIMARY KEY (`id`),
  ADD KEY `teacher_id` (`teacher_id`),
  ADD KEY `course_id` (`course_id`);

--
-- Indexes for table `terms`
--
ALTER TABLE `terms`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`id`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `categories`
--
ALTER TABLE `categories`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=11;

--
-- AUTO_INCREMENT for table `classes`
--
ALTER TABLE `classes`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `courses`
--
ALTER TABLE `courses`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=178;

--
-- AUTO_INCREMENT for table `enrolls`
--
ALTER TABLE `enrolls`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `prerequisites`
--
ALTER TABLE `prerequisites`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `rooms`
--
ALTER TABLE `rooms`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=30;

--
-- AUTO_INCREMENT for table `settings`
--
ALTER TABLE `settings`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=6;

--
-- AUTO_INCREMENT for table `students`
--
ALTER TABLE `students`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `teachers`
--
ALTER TABLE `teachers`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `teacher_class`
--
ALTER TABLE `teacher_class`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `terms`
--
ALTER TABLE `terms`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `users`
--
ALTER TABLE `users`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=28;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `classes`
--
ALTER TABLE `classes`
  ADD CONSTRAINT `classes_ibfk_1` FOREIGN KEY (`term_id`) REFERENCES `terms` (`id`),
  ADD CONSTRAINT `classes_ibfk_2` FOREIGN KEY (`course_id`) REFERENCES `courses` (`id`),
  ADD CONSTRAINT `classes_ibfk_3` FOREIGN KEY (`teacher_id`) REFERENCES `teachers` (`id`),
  ADD CONSTRAINT `classes_ibfk_4` FOREIGN KEY (`room_id`) REFERENCES `rooms` (`id`);

--
-- Constraints for table `courses`
--
ALTER TABLE `courses`
  ADD CONSTRAINT `courses_ibfk_1` FOREIGN KEY (`category_id`) REFERENCES `categories` (`id`);

--
-- Constraints for table `enrolls`
--
ALTER TABLE `enrolls`
  ADD CONSTRAINT `enrolls_ibfk_1` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`),
  ADD CONSTRAINT `enrolls_ibfk_2` FOREIGN KEY (`class_id`) REFERENCES `classes` (`id`);

--
-- Constraints for table `prerequisites`
--
ALTER TABLE `prerequisites`
  ADD CONSTRAINT `prerequisites_ibfk_1` FOREIGN KEY (`class_id`) REFERENCES `classes` (`id`),
  ADD CONSTRAINT `prerequisites_ibfk_2` FOREIGN KEY (`course_id`) REFERENCES `courses` (`id`);

--
-- Constraints for table `teacher_class`
--
ALTER TABLE `teacher_class`
  ADD CONSTRAINT `teacher_class_ibfk_1` FOREIGN KEY (`teacher_id`) REFERENCES `teachers` (`id`),
  ADD CONSTRAINT `teacher_class_ibfk_2` FOREIGN KEY (`course_id`) REFERENCES `courses` (`id`);
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
