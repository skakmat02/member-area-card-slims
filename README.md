# slims-member-area-card

## Author
**Name**: Agus Setyawan

## Plugin Information
- **Plugin Name**: slims-member-area-card
- **Author**: Agus Setyawan
- **SLiMS Version**: 9.5.1

---
Feel free to use and contribute to this project. For any issues or feedback, don’t hesitate to contact me!


A plugin to enhance the Member Area functionality in SLiMS (Senayan Library Management System). This plugin introduces a visually appealing library membership card with features like QR code generation, fullscreen display, and dynamic interaction for members.

## Features
- **Library Membership Card**: Displays a personalized membership card with details such as name, ID, email, institution, and membership expiration date.
- **QR Code Integration**: Automatically generates a QR code based on the member's ID.
- **Fullscreen Mode and Print**: Allows users to view the card in fullscreen mode for better visibility, especially on mobile devices and print it.
- **Responsive Design**: Optimized for both desktop and mobile devices with a modern and sleek UI.
- **Easy Integration**: Plug-and-play setup compatible with SLiMS version 9.5.1.

## Requirements
- **SLiMS Version**: 9.5.1.
- **JavaScript Library**: To display QR codes, place `qrcode.min.js` in the `pages` directory. The rest of the card remains usable when this optional file is absent.

## Installation Instructions
1. **Download the Plugin**  
   Download the plugin from [GitHub](https://github.com/skakmat02/member_area_card_slims).

2. **Extract to Plugins Folder**  
   Extract the downloaded plugin into the `plugins` folder of your SLiMS installation.

3. **Ensure Correct Plugin Name**  
   Ensure the folder name is `slims-member-area-card`.

4. **Activate the Plugin**  
   Log in as a super admin, click the "System" menu, select the "Plugin" submenu, and activate the plugin.
5. **Check on Member Area Page** 
   Check the Member Area to find the "My Card" tab with the updated features.


## How to Use
1. Log in to the Member Area.
2. Navigate to the "My Card" tab to view the updated membership card.
3. Use the **Fullscreen** button to expand the card, and the **Minimize** button to return to the normal view.

## Compatibility
This branch has been converted for SLiMS version 9.5.1. The member login, CAPTCHA, reservation, and OPAC response handling follow the APIs available in SLiMS 9.5.1. The member bookmark tab is not included because that feature was introduced after SLiMS 9.5.1.



