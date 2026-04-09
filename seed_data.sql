USE adpay;

-- Clear existing ads
DELETE FROM ad_views;
DELETE FROM ads;

-- Insert all 150 apps with real values from the document
INSERT INTO ads (id, name, category, value, icon_emoji, icon_url, duration, status, description) VALUES
-- Social Media (1-5)
(1, 'TikTok', 'Social Media', 22.50, '🎵', 'https://cdn.simpleicons.org/tiktok/010101', 30, 'active', 'Short-form video entertainment platform'),
(2, 'Instagram', 'Social Media', 21.00, '📸', 'https://cdn.simpleicons.org/instagram/E4405F', 30, 'active', 'Photo and video sharing social network'),
(3, 'Facebook', 'Social Media', 20.50, '📘', 'https://cdn.simpleicons.org/facebook/1877F2', 30, 'active', 'Social networking platform'),
(4, 'Snapchat', 'Social Media', 19.80, '👻', 'https://cdn.simpleicons.org/snapchat/FFFC00', 30, 'active', 'Multimedia messaging app'),
(5, 'Pinterest', 'Social Media', 18.90, '📌', 'https://cdn.simpleicons.org/pinterest/BD081C', 30, 'active', 'Visual discovery and bookmarking platform'),

-- Video Streaming (6-10)
(6, 'YouTube', 'Video', 23.00, '▶️', 'https://cdn.simpleicons.org/youtube/FF0000', 30, 'active', 'Video sharing platform'),
(7, 'Hulu', 'Video', 22.00, '📺', 'https://cdn.simpleicons.org/hulu/1CE783', 30, 'active', 'Streaming TV shows and movies'),
(8, 'Disney+', 'Video', 21.50, '✨', 'https://cdn.simpleicons.org/disneyplus/1E90FF', 30, 'active', 'Disney, Marvel, Star Wars streaming'),
(9, 'Netflix', 'Video', 20.00, '🎬', 'https://cdn.simpleicons.org/netflix/E50914', 30, 'active', 'Movies and TV shows streaming'),
(10, 'Peacock', 'Video', 19.20, '🦚', 'https://cdn.simpleicons.org/peacock/000000', 30, 'active', 'NBCUniversal streaming service'),

-- Music (11-15)
(11, 'Spotify', 'Music', 21.80, '🎵', 'https://cdn.simpleicons.org/spotify/1DB954', 30, 'active', 'Music streaming platform'),
(12, 'Apple Music', 'Music', 21.00, '🍎', 'https://cdn.simpleicons.org/applemusic/FA243C', 30, 'active', 'Apple music streaming service'),
(13, 'Pandora', 'Music', 19.50, '📻', 'https://cdn.simpleicons.org/pandora/224B9A', 30, 'active', 'Internet radio and music streaming'),
(14, 'SoundCloud', 'Music', 18.50, '☁️', 'https://cdn.simpleicons.org/soundcloud/FF3300', 30, 'active', 'Audio distribution platform'),
(15, 'Tidal', 'Music', 20.20, '🌊', 'https://cdn.simpleicons.org/tidal/000000', 30, 'active', 'Hi-fi music streaming service'),

-- Shopping (16-20)
(16, 'Amazon Shopping', 'Shopping', 23.50, '📦', 'https://cdn.simpleicons.org/amazon/FF9900', 30, 'active', 'Online shopping marketplace'),
(17, 'Walmart', 'Shopping', 22.80, '🛒', 'https://cdn.simpleicons.org/walmart/0071CE', 30, 'active', 'Retail shopping app'),
(18, 'Target', 'Shopping', 21.40, '🎯', 'https://cdn.simpleicons.org/target/CC0000', 30, 'active', 'Retail shopping platform'),
(19, 'eBay', 'Shopping', 20.60, '🛍️', 'https://cdn.simpleicons.org/ebay/E53238', 30, 'active', 'Online auction and shopping'),
(20, 'Etsy', 'Shopping', 19.70, '🧵', 'https://cdn.simpleicons.org/etsy/F1645E', 30, 'active', 'Handmade and vintage marketplace'),

-- Food Delivery (21-25)
(21, 'DoorDash', 'Food', 22.30, '🚪', 'https://cdn.simpleicons.org/doordash/FF3008', 30, 'active', 'Food delivery service'),
(22, 'Uber Eats', 'Food', 21.90, '🍔', 'https://cdn.simpleicons.org/ubereats/5FB709', 30, 'active', 'Food ordering and delivery'),
(23, 'Grubhub', 'Food', 20.80, '🍕', 'https://cdn.simpleicons.org/grubhub/F63440', 30, 'active', 'Online food ordering'),
(24, 'Instacart', 'Food', 21.20, '🛒', 'https://cdn.simpleicons.org/instacart/43B02A', 30, 'active', 'Grocery delivery service'),
(25, 'Chipotle', 'Food', 19.40, '🌯', 'https://cdn.simpleicons.org/chipotle/CB333B', 30, 'active', 'Fast casual restaurant app'),

-- Finance (26-30)
(26, 'Robinhood', 'Finance', 23.20, '🐓', 'https://cdn.simpleicons.org/robinhood/00C805', 30, 'active', 'Commission-free investing'),
(27, 'Cash App', 'Finance', 22.60, '💰', 'https://cdn.simpleicons.org/cashapp/00C244', 30, 'active', 'Money transfer app'),
(28, 'PayPal', 'Finance', 21.70, '💳', 'https://cdn.simpleicons.org/paypal/00457C', 30, 'active', 'Online payments system'),
(29, 'Venmo', 'Finance', 20.90, '💸', 'https://cdn.simpleicons.org/venmo/3D95CE', 30, 'active', 'Social payment app'),
(30, 'Coinbase', 'Finance', 22.10, '₿', 'https://cdn.simpleicons.org/coinbase/0052FF', 30, 'active', 'Cryptocurrency exchange'),

-- Education (31-35)
(31, 'Duolingo', 'Education', 20.30, '🦉', 'https://cdn.simpleicons.org/duolingo/58CC71', 30, 'active', 'Language learning platform'),
(32, 'Khan Academy', 'Education', 19.80, '📚', 'https://cdn.simpleicons.org/khanacademy/14BF96', 30, 'active', 'Free educational resources'),
(33, 'Chegg', 'Education', 21.10, '📖', 'https://cdn.simpleicons.org/chegg/FF6600', 30, 'active', 'Textbook and tutoring service'),
(34, 'Coursera', 'Education', 22.40, '🎓', 'https://cdn.simpleicons.org/coursera/2A73CC', 30, 'active', 'Online course platform'),
(35, 'Udemy', 'Education', 21.60, '📝', 'https://cdn.simpleicons.org/udemy/EC5252', 30, 'active', 'Online learning marketplace'),

-- Fitness (36-40)
(36, 'Nike', 'Fitness', 21.30, '👟', 'https://cdn.simpleicons.org/nike/111111', 30, 'active', 'Sports and fitness app'),
(37, 'MyFitnessPal', 'Fitness', 20.10, '💪', 'https://cdn.simpleicons.org/myfitnesspal/4C8B9C', 30, 'active', 'Calorie counter and diet tracker'),
(38, 'Peloton', 'Fitness', 22.70, '🚴', 'https://cdn.simpleicons.org/peloton/181818', 30, 'active', 'Fitness and workout platform'),
(39, 'Strava', 'Fitness', 19.90, '🏃', 'https://cdn.simpleicons.org/strava/FC4C02', 30, 'active', 'Athletic tracking app'),
(40, 'Headspace', 'Fitness', 20.40, '🧘', 'https://cdn.simpleicons.org/headspace/F47D31', 30, 'active', 'Meditation and mindfulness'),

-- Navigation (41-45)
(41, 'Google Maps', 'Navigation', 21.50, '🗺️', 'https://cdn.simpleicons.org/googlemaps/4285F4', 30, 'active', 'Maps and navigation'),
(42, 'Waze', 'Navigation', 20.70, '🚗', 'https://cdn.simpleicons.org/waze/33CCFF', 30, 'active', 'GPS navigation app'),
(43, 'Uber', 'Navigation', 22.00, '🚕', 'https://cdn.simpleicons.org/uber/000000', 30, 'active', 'Ride-hailing service'),
(44, 'Lyft', 'Navigation', 21.00, '🚙', 'https://cdn.simpleicons.org/lyft/FF00BF', 30, 'active', 'Ride-sharing app'),
(45, 'GasBuddy', 'Navigation', 18.80, '⛽', 'https://cdn.simpleicons.org/gasbuddy/FFFFFF', 30, 'active', 'Fuel price finder'),

-- Travel (46-50)
(46, 'Airbnb', 'Travel', 23.10, '🏠', 'https://cdn.simpleicons.org/airbnb/FF5A5F', 30, 'active', 'Vacation rental marketplace'),
(47, 'Expedia', 'Travel', 22.50, '✈️', 'https://cdn.simpleicons.org/expedia/0064D2', 30, 'active', 'Travel booking platform'),
(48, 'Hotels.com', 'Travel', 21.80, '🏨', 'https://cdn.simpleicons.org/hotelsdotcom/FF6900', 30, 'active', 'Hotel booking service'),
(49, 'Booking.com', 'Travel', 22.20, '🌍', 'https://cdn.simpleicons.org/bookingdotcom/003580', 30, 'active', 'Online travel agency'),
(50, 'KAYAK', 'Travel', 21.40, '🔍', 'https://cdn.simpleicons.org/kayak/00A0DF', 30, 'active', 'Travel search engine'),

-- Gaming (51-55)
(51, 'Roblox', 'Gaming', 20.50, '🧸', 'https://cdn.simpleicons.org/roblox/000000', 30, 'active', 'Online game platform'),
(52, 'Candy Crush', 'Gaming', 19.20, '🍬', 'https://cdn.simpleicons.org/candycrushsaga/FF5C8A', 30, 'active', 'Match-three puzzle game'),
(53, 'Pokemon GO', 'Gaming', 21.00, '⚡', 'https://cdn.simpleicons.org/pokemon/FFCB05', 30, 'active', 'Augmented reality game'),
(54, 'Clash of Clans', 'Gaming', 20.80, '🏰', 'https://cdn.simpleicons.org/clashofclans/00A3E0', 30, 'active', 'Strategy mobile game'),
(55, 'Among Us', 'Gaming', 19.60, '👾', 'https://cdn.simpleicons.org/amongus/1F5E3B', 30, 'active', 'Multiplayer party game'),

-- Productivity (56-60)
(56, 'Zoom', 'Productivity', 21.90, '📹', 'https://cdn.simpleicons.org/zoom/2D8CFF', 30, 'active', 'Video conferencing platform'),
(57, 'Slack', 'Productivity', 22.30, '💬', 'https://cdn.simpleicons.org/slack/4A154B', 30, 'active', 'Team communication tool'),
(58, 'Microsoft Teams', 'Productivity', 22.00, '👥', 'https://cdn.simpleicons.org/microsoftteams/6264A7', 30, 'active', 'Business collaboration platform'),
(59, 'Notion', 'Productivity', 20.60, '📄', 'https://cdn.simpleicons.org/notion/000000', 30, 'active', 'Note-taking and organization'),
(60, 'Trello', 'Productivity', 19.80, '📋', 'https://cdn.simpleicons.org/trello/0079BF', 30, 'active', 'Project management tool'),

-- Utility (61-65)
(61, 'Weather Channel', 'Utility', 18.90, '⛅', 'https://cdn.simpleicons.org/weatherdotcom/FF6B35', 30, 'active', 'Weather forecast app'),
(62, 'AccuWeather', 'Utility', 19.30, '🌡️', 'https://cdn.simpleicons.org/accuweather/FF6600', 30, 'active', 'Weather forecasting'),
(63, 'Shazam', 'Utility', 18.50, '🎤', 'https://cdn.simpleicons.org/shazam/0088FF', 30, 'active', 'Music identification'),
(64, 'Yelp', 'Utility', 20.10, '⭐', 'https://cdn.simpleicons.org/yelp/D32323', 30, 'active', 'Local business reviews'),
(65, 'Google Photos', 'Utility', 19.70, '🖼️', 'https://cdn.simpleicons.org/googlephotos/4285F4', 30, 'active', 'Photo storage and sharing'),

-- Dating (66-70)
(66, 'Hinge', 'Dating', 21.60, '💕', 'https://cdn.simpleicons.org/hinge/FF4D4D', 30, 'active', 'Dating app'),
(67, 'Bumble', 'Dating', 22.00, '🐝', 'https://cdn.simpleicons.org/bumble/FCAF58', 30, 'active', 'Dating and networking'),
(68, 'Tinder', 'Dating', 22.80, '🔥', 'https://cdn.simpleicons.org/tinder/FF6B6B', 30, 'active', 'Dating app'),
(69, 'Match', 'Dating', 21.20, '❤️', 'https://cdn.simpleicons.org/match/FF6600', 30, 'active', 'Online dating service'),
(70, 'OkCupid', 'Dating', 20.40, '💘', 'https://cdn.simpleicons.org/okcupid/FF6600', 30, 'active', 'Dating platform'),

-- Wellness (71-75)
(71, 'Calm', 'Wellness', 21.00, '😌', 'https://cdn.simpleicons.org/calm/2E8B57', 30, 'active', 'Meditation and sleep app'),
(72, 'BetterHelp', 'Wellness', 22.50, '🫂', 'https://cdn.simpleicons.org/betterhelp/000000', 30, 'active', 'Online therapy platform'),
(73, 'Noom', 'Wellness', 21.80, '🍎', 'https://cdn.simpleicons.org/noom/4D9F6B', 30, 'active', 'Weight loss program'),
(74, 'Weight Watchers', 'Wellness', 20.70, '⚖️', 'https://cdn.simpleicons.org/weightwatchers/0066B3', 30, 'active', 'Weight management'),
(75, 'Teladoc', 'Wellness', 22.10, '🏥', 'https://cdn.simpleicons.org/teladoc/00A6A6', 30, 'active', 'Telehealth service'),

-- Creative (76-80)
(76, 'Adobe Express', 'Creative', 21.40, '🎨', 'https://cdn.simpleicons.org/adobe/FF0000', 30, 'active', 'Graphic design tool'),
(77, 'Canva', 'Creative', 22.00, '🖌️', 'https://cdn.simpleicons.org/canva/00C4CC', 30, 'active', 'Design platform'),
(78, 'PicsArt', 'Creative', 20.80, '🎭', 'https://cdn.simpleicons.org/picsart/1A1A1A', 30, 'active', 'Photo editing app'),
(79, 'VSCO', 'Creative', 19.90, '🎞️', 'https://cdn.simpleicons.org/vsco/000000', 30, 'active', 'Photo editing and sharing'),
(80, 'Lightroom', 'Creative', 21.70, '🌈', 'https://cdn.simpleicons.org/adobelightroom/31A8FF', 30, 'active', 'Photo editing software'),

-- Books (81-85)
(81, 'Kindle', 'Books', 20.30, '📱', 'https://cdn.simpleicons.org/amazon/FF9900', 30, 'active', 'E-reader app'),
(82, 'Audible', 'Books', 21.50, '🎧', 'https://cdn.simpleicons.org/audible/FEF100', 30, 'active', 'Audiobook service'),
(83, 'Libby', 'Books', 19.60, '📖', 'https://cdn.simpleicons.org/overdrive/FF6600', 30, 'active', 'Library e-book app'),
(84, 'Wattpad', 'Books', 19.10, '📝', 'https://cdn.simpleicons.org/wattpad/FF7A00', 30, 'active', 'Story sharing platform'),
(85, 'Goodreads', 'Books', 18.80, '📚', 'https://cdn.simpleicons.org/goodreads/553B08', 30, 'active', 'Book recommendation platform'),

-- Sports (86-90)
(86, 'ESPN', 'Sports', 21.20, '📺', 'https://cdn.simpleicons.org/espn/FF0000', 30, 'active', 'Sports news and scores'),
(87, 'NFL', 'Sports', 22.40, '🏈', 'https://cdn.simpleicons.org/nfl/013369', 30, 'active', 'National Football League app'),
(88, 'NBA', 'Sports', 22.60, '🏀', 'https://cdn.simpleicons.org/nba/1D428A', 30, 'active', 'Basketball league app'),
(89, 'MLB', 'Sports', 21.80, '⚾', 'https://cdn.simpleicons.org/mlb/000000', 30, 'active', 'Baseball league app'),
(90, 'NHL', 'Sports', 21.00, '🏒', 'https://cdn.simpleicons.org/nhl/000000', 30, 'active', 'Hockey league app'),

-- News (91-95)
(91, 'CNN', 'News', 20.90, '📰', 'https://cdn.simpleicons.org/cnn/CC0000', 30, 'active', 'News network'),
(92, 'Fox News', 'News', 21.30, '🦊', 'https://cdn.simpleicons.org/foxnews/CC0000', 30, 'active', 'News media'),
(93, 'BBC News', 'News', 20.50, '🌍', 'https://cdn.simpleicons.org/bbc/000000', 30, 'active', 'British news service'),
(94, 'NPR One', 'News', 19.70, '📻', 'https://cdn.simpleicons.org/npr/FFFFFF', 30, 'active', 'Radio news app'),
(95, 'Reuters', 'News', 20.20, '📡', 'https://cdn.simpleicons.org/reuters/FF8000', 30, 'active', 'International news agency'),

-- Payments (96-100)
(96, 'Venmo Pay', 'Payments', 21.80, '💸', 'https://cdn.simpleicons.org/venmo/3D95CE', 30, 'active', 'Payment app'),
(97, 'Zelle', 'Payments', 21.40, '💵', 'https://cdn.simpleicons.org/zelle/6D6E71', 30, 'active', 'Bank payment service'),
(98, 'Google Pay', 'Payments', 22.20, '💳', 'https://cdn.simpleicons.org/googlepay/5F6368', 30, 'active', 'Digital wallet'),
(99, 'Apple Pay', 'Payments', 22.80, '🍎', 'https://cdn.simpleicons.org/applepay/000000', 30, 'active', 'Mobile payment service'),
(100, 'Stripe', 'Payments', 23.00, '💳', 'https://cdn.simpleicons.org/stripe/008CDD', 30, 'active', 'Payment processing'),

-- Smart Home (101-105)
(101, 'Ring', 'Smart Home', 22.10, '🔔', 'https://cdn.simpleicons.org/ring/1E9EB2', 30, 'active', 'Smart doorbell app'),
(102, 'Nest', 'Smart Home', 21.90, '🌡️', 'https://cdn.simpleicons.org/nest/00A79E', 30, 'active', 'Smart home platform'),
(103, 'SmartThings', 'Smart Home', 21.20, '🏠', 'https://cdn.simpleicons.org/smartthings/000000', 30, 'active', 'IoT device management'),
(104, 'Alexa', 'Smart Home', 22.40, '🔊', 'https://cdn.simpleicons.org/amazonalexa/00CAFF', 30, 'active', 'Voice assistant app'),
(105, 'Google Home', 'Smart Home', 21.60, '🏠', 'https://cdn.simpleicons.org/googlehome/4285F4', 30, 'active', 'Smart home controller'),

-- Health (106-110)
(106, 'GoodRx', 'Health', 22.30, '💊', 'https://cdn.simpleicons.org/goodrx/FF6600', 30, 'active', 'Prescription savings'),
(107, 'CVS Pharmacy', 'Health', 21.50, '🏪', 'https://cdn.simpleicons.org/cvs/CC0000', 30, 'active', 'Pharmacy app'),
(108, 'Walgreens', 'Health', 21.00, '💊', 'https://cdn.simpleicons.org/walgreens/FF6600', 30, 'active', 'Pharmacy and health'),
(109, 'HealthTap', 'Health', 20.80, '👨‍⚕️', 'https://cdn.simpleicons.org/healthtap/00A1DF', 30, 'active', 'Telehealth service'),
(110, 'WebMD', 'Health', 20.10, '🏥', 'https://cdn.simpleicons.org/webmd/008000', 30, 'active', 'Health information'),

-- Home Services (111-115)
(111, 'Angi', 'Home Services', 21.70, '🔧', 'https://cdn.simpleicons.org/angi/FF6600', 30, 'active', 'Home services marketplace'),
(112, 'TaskRabbit', 'Home Services', 21.30, '🛠️', 'https://cdn.simpleicons.org/taskrabbit/000000', 30, 'active', 'Task outsourcing'),
(113, 'Thumbtack', 'Home Services', 20.90, '📌', 'https://cdn.simpleicons.org/thumbtack/007B8A', 30, 'active', 'Local services booking'),
(114, 'HomeAdvisor', 'Home Services', 20.60, '🏠', 'https://cdn.simpleicons.org/homeadvisor/FF6600', 30, 'active', 'Home improvement services'),
(115, 'Houzz', 'Home Services', 20.20, '🏡', 'https://cdn.simpleicons.org/houzz/4DBC5F', 30, 'active', 'Home remodeling design'),

-- Professional (116-120)
(116, 'LinkedIn', 'Professional', 22.90, '🔗', 'https://cdn.simpleicons.org/linkedin/0A66C2', 30, 'active', 'Professional networking'),
(117, 'Indeed', 'Professional', 22.50, '💼', 'https://cdn.simpleicons.org/indeed/003A9B', 30, 'active', 'Job search platform'),
(118, 'Glassdoor', 'Professional', 21.80, '🏢', 'https://cdn.simpleicons.org/glassdoor/0CAA41', 30, 'active', 'Company reviews and jobs'),
(119, 'ZipRecruiter', 'Professional', 21.40, '📋', 'https://cdn.simpleicons.org/ziprecruiter/4B5B6C', 30, 'active', 'Job search app'),
(120, 'Monster', 'Professional', 20.80, '👹', 'https://cdn.simpleicons.org/monster/000000', 30, 'active', 'Job search platform'),

-- Classifieds (121-125)
(121, 'Craigslist', 'Classifieds', 18.90, '📰', 'https://cdn.simpleicons.org/craigslist/660000', 30, 'active', 'Classified ads'),
(122, 'OfferUp', 'Classifieds', 19.50, '🛍️', 'https://cdn.simpleicons.org/offerup/FF6F00', 30, 'active', 'Local marketplace'),
(123, 'Facebook Marketplace', 'Classifieds', 20.30, '📱', 'https://cdn.simpleicons.org/facebook/1877F2', 30, 'active', 'Buy and sell locally'),
(124, 'Poshmark', 'Classifieds', 20.70, '👗', 'https://cdn.simpleicons.org/poshmark/FF6600', 30, 'active', 'Fashion marketplace'),
(125, 'Mercari', 'Classifieds', 19.80, '🛒', 'https://cdn.simpleicons.org/mercari/FF6600', 30, 'active', 'Selling app'),

-- Beauty (126-130)
(126, 'Sephora', 'Beauty', 21.00, '💄', 'https://cdn.simpleicons.org/sephora/4A4A4A', 30, 'active', 'Beauty products store'),
(127, 'Ulta Beauty', 'Beauty', 21.50, '💅', 'https://cdn.simpleicons.org/ulta/FF6600', 30, 'active', 'Cosmetics retailer'),
(128, 'Sally Beauty', 'Beauty', 19.80, '✂️', 'https://cdn.simpleicons.org/sallybeauty/FF6600', 30, 'active', 'Beauty supply store'),
(129, 'IPSY', 'Beauty', 20.40, '💄', 'https://cdn.simpleicons.org/ipsy/FF6600', 30, 'active', 'Beauty subscription box'),
(130, 'Birchbox', 'Beauty', 19.60, '📦', 'https://cdn.simpleicons.org/birchbox/FF6600', 30, 'active', 'Beauty sample service'),

-- Home Decor (131-135)
(131, 'Wayfair', 'Home Decor', 22.00, '🛋️', 'https://cdn.simpleicons.org/wayfair/000000', 30, 'active', 'Home goods shopping'),
(132, 'IKEA', 'Home Decor', 21.60, '🪑', 'https://cdn.simpleicons.org/ikea/0058A3', 30, 'active', 'Furniture and home goods'),
(133, 'Overstock', 'Home Decor', 20.80, '🏠', 'https://cdn.simpleicons.org/overstock/FF6600', 30, 'active', 'Online retailer'),
(134, 'Pottery Barn', 'Home Decor', 21.20, '🏺', 'https://cdn.simpleicons.org/potterybarn/000000', 30, 'active', 'Home furnishings'),
(135, 'Crate & Barrel', 'Home Decor', 21.80, '📦', 'https://cdn.simpleicons.org/crateandbarrel/000000', 30, 'active', 'Home decor store'),

-- Real Estate (136-140)
(136, 'Zillow', 'Real Estate', 23.30, '🏠', 'https://cdn.simpleicons.org/zillow/006AFF', 30, 'active', 'Real estate marketplace'),
(137, 'Realtor.com', 'Real Estate', 22.80, '🔑', 'https://cdn.simpleicons.org/realtor/FF6600', 30, 'active', 'Property listings'),
(138, 'Redfin', 'Real Estate', 22.50, '🏘️', 'https://cdn.simpleicons.org/redfin/FF0000', 30, 'active', 'Real estate brokerage'),
(139, 'Trulia', 'Real Estate', 22.00, '📍', 'https://cdn.simpleicons.org/trulia/00A661', 30, 'active', 'Property search'),
(140, 'Opendoor', 'Real Estate', 21.70, '🚪', 'https://cdn.simpleicons.org/opendoor/000000', 30, 'active', 'Home buying/selling platform'),

-- Insurance (141-145)
(141, 'Progressive', 'Insurance', 22.40, '🛡️', 'https://cdn.simpleicons.org/progressive/FF0000', 30, 'active', 'Insurance services'),
(142, 'Geico', 'Insurance', 22.00, '🦎', 'https://cdn.simpleicons.org/geico/004B8D', 30, 'active', 'Auto insurance'),
(143, 'State Farm', 'Insurance', 21.60, '🏠', 'https://cdn.simpleicons.org/statefarm/000000', 30, 'active', 'Insurance company'),
(144, 'Allstate', 'Insurance', 21.20, '🤝', 'https://cdn.simpleicons.org/allstate/004B87', 30, 'active', 'Insurance services'),
(145, 'Lemonade', 'Insurance', 20.80, '🍋', 'https://cdn.simpleicons.org/lemonade/FFCC00', 30, 'active', 'Digital insurance'),

-- Additional apps to reach 150 (146-150)
(146, 'TripAdvisor', 'Travel', 21.30, '✈️', 'https://cdn.simpleicons.org/tripadvisor/00A680', 30, 'active', 'Travel planning and reviews'),
(147, 'Fandango', 'Entertainment', 19.90, '🎬', 'https://cdn.simpleicons.org/fandango/FF7300', 30, 'active', 'Movie tickets'),
(148, 'Eventbrite', 'Events', 20.50, '🎟️', 'https://cdn.simpleicons.org/eventbrite/FF8000', 30, 'active', 'Event discovery and ticketing'),
(149, 'OpenTable', 'Food', 20.20, '🍽️', 'https://cdn.simpleicons.org/opentable/FF6600', 30, 'active', 'Restaurant reservations'),
(150, 'Groupon', 'Shopping', 19.50, '🏷️', 'https://cdn.simpleicons.org/groupon/53A318', 30, 'active', 'Deals and discounts marketplace');

-- Verify count
SELECT COUNT(*) as total_apps FROM ads;