jQuery(document).ready(function($){
    $('.import_data').on('click',function(e){
        e.preventDefault();
        nonce = $('.import_data_nonce').attr("data-nonce");
        imageCover = $('input[name=image_cover]').val();
        imageBanner = $('input[name=image_banner]').val();
        romaji = $('input[name=romaji]').val();
        native = $('input[name=native]').val();
        english = $('input[name=english]').val();
        karya = $('input[name=source]').val();
        episode = $('input[name=episode]').val();
        start_date = $('input[name=startDate]').val();
        year = $('input[name=year]').val();
        format = $('input[name=format]').val();
        season = $('input[name=season]').val();
        rating = $('input[name=rating]').val();
        sinopsis = $('textarea[name=description]').val();
        sutradara = $('input[name=director]').val();
        studio = $('input[name=studio]').val();
        
        trailer = $('.autonime-video iframe').attr('src');
        tags = $('input[name=tags]').val();
        genres = $('input[name=genres]').val();
        staff = $('textarea[name=all_staff]').text();
        character = $('textarea[name=character]').text();
        character_parse = JSON.parse(character);
        referer = $('input[name=referer]').val();
        animeID = $('input[name=animeID]').val();   
        eksternal_link = $('textarea[name=animeLink]').val(); 
        links = JSON.parse(eksternal_link);        
               



        data = {
            animeID,
            imageCover:imageCover,
            imageBanner:imageBanner,
            romaji:romaji,
            native:native,
            english:english,
            startDate:start_date,
            karya:karya,
            episode:episode,
            year:year,
            format:format,
            season:season,
            rating:rating,
            sinopsis:sinopsis,
            sutradara:sutradara,
            studio:studio,
            eksternal_link:links,            
            trailer:trailer,
            tags:tags,
            genres:genres,
            staff:staff,
            character:character_parse
        };

        $.ajax({
         type : "post",
         dataType : "json",
         url : myAjax.ajaxurl,
         data : {action: "import_anime", nonce: nonce,data:data},
         success: function(response) {
            if(response.code == '200'){  
                let text = (response.message == 'Update Data')?'update success..':'input success..';
                $('button.import_data').text(text).css({'background-color':'#00b538','border-color':'#00b538'});
                setTimeout(()=>{
                    window.location.href = referer
                },2000)
            }
         },
         beforeSend: function(reponse){            
            $('button.import_data').text('please wait...');
         },
         error: function(error){
            console.log(error);
         }
      });    
    })
})